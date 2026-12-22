<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\DataRequestResolutionInput;
use App\Entity\DataRequest;
use App\Entity\Professor;
use App\Entity\Review;
use App\Entity\User;
use App\Enum\DataRequestStatus;
use App\Enum\DataRequestType;
use App\Enum\ProfessorStatus;
use App\Enum\ReportStatus;
use App\Repository\DataRequestRepository;
use App\Repository\ProfessorRepository;
use App\Repository\ReviewCommentRepository;
use App\Repository\ReviewRepository;
use App\Service\CatalogModerator;
use App\Service\Notifier;
use App\Service\ProfessorErasure;
use App\Service\ReportCloser;
use App\Service\ReviewAggregate;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Uid\Uuid;

/**
 * POST /data_requests/{id}/resolve (Sprint 5, I5.2). Matriz de transiciones
 * completa (ver comentario en DataRequest.php) — a diferencia de Report
 * (solo pending->{resolved,dismissed}), aquí hay 4 estados con
 * transiciones intermedias, así que el guard de idempotencia debe cubrir
 * la matriz entera, no solo "no resolver dos veces".
 *
 * @implements ProcessorInterface<DataRequestResolutionInput, DataRequest>
 */
final class DataRequestResolutionProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly DataRequestRepository $dataRequests,
        private readonly ProfessorRepository $professors,
        private readonly ReviewRepository $reviews,
        private readonly ReviewCommentRepository $reviewComments,
        private readonly Security $security,
        private readonly ReviewAggregate $aggregate,
        private readonly ProfessorErasure $erasure,
        private readonly CatalogModerator $catalogModerator,
        private readonly ReportCloser $reportCloser,
        private readonly Notifier $notifier,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): DataRequest
    {
        $id = $uriVariables['id'] ?? null;
        $uuid = $id instanceof Uuid ? $id : (\is_string($id) && Uuid::isValid($id) ? Uuid::fromString($id) : null);
        $dataRequest = null !== $uuid ? $this->dataRequests->find($uuid) : null;

        if (null === $dataRequest) {
            throw new NotFoundHttpException();
        }

        // Estados terminales: cualquier transición se rechaza, incluida
        // resolved->in_review/rejected->in_review (reabrir un caso cerrado
        // significa crear un nuevo DataRequest, no reutilizar este).
        if (\in_array($dataRequest->getStatus(), [DataRequestStatus::Resolved, DataRequestStatus::Rejected], true)) {
            throw new ConflictHttpException(sprintf('Esta solicitud ya está "%s", es un estado terminal.', $dataRequest->getStatus()->value));
        }

        $admin = $this->security->getUser();
        \assert($admin instanceof User);

        if (null !== $data->professorId && '' !== $data->professorId) {
            $dataRequest->setProfessor($this->resolveProfessor($data->professorId));
        }

        // Antes que la acción: el motivo de un rechazo va en su correo, y una
        // supresión tiene que poder borrar la nota. Sin nota, se conserva la que
        // había.
        if (null !== $data->resolutionNote) {
            $dataRequest->setResolutionNote($data->resolutionNote);
        }

        match ($data->action) {
            'move_to_in_review' => $this->moveToInReview($dataRequest),
            'verify_identity' => $this->verifyIdentity($dataRequest, $admin),
            'revert_to_pending' => $this->revertToPending($dataRequest),
            'reject' => $this->reject($dataRequest, $admin),
            'resolve' => $this->resolve($dataRequest, $admin),
            default => throw new ConflictHttpException(sprintf('Acción desconocida: "%s".', $data->action)),
        };

        $this->entityManager->flush();
        $this->notifier->send();

        return $dataRequest;
    }

    private function moveToInReview(DataRequest $dataRequest): void
    {
        if (DataRequestStatus::Pending !== $dataRequest->getStatus()) {
            throw new ConflictHttpException('Solo se puede pasar a revisión una solicitud pending.');
        }

        $dataRequest->setStatus(DataRequestStatus::InReview);
    }

    private function verifyIdentity(DataRequest $dataRequest, User $admin): void
    {
        if (DataRequestStatus::InReview !== $dataRequest->getStatus()) {
            throw new ConflictHttpException('La identidad solo se acredita sobre una solicitud en revisión (in_review).');
        }

        $dataRequest->setIdentityVerifiedAt(new \DateTimeImmutable())->setIdentityVerifiedBy($admin);
    }

    private function revertToPending(DataRequest $dataRequest): void
    {
        if (DataRequestStatus::InReview !== $dataRequest->getStatus()) {
            throw new ConflictHttpException('Solo se puede revertir a pending una solicitud en revisión.');
        }

        $dataRequest->setStatus(DataRequestStatus::Pending);
    }

    private function reject(DataRequest $dataRequest, User $admin): void
    {
        if (!\in_array($dataRequest->getStatus(), [DataRequestStatus::Pending, DataRequestStatus::InReview], true)) {
            throw new ConflictHttpException('Solo se puede rechazar una solicitud pending o in_review.');
        }

        $dataRequest->setStatus(DataRequestStatus::Rejected)
            ->setResolvedBy($admin)
            ->setResolvedAt(new \DateTimeImmutable());

        // Art. 12.4 RGPD: hay que decir que no se atiende, por qué y ante quién
        // se puede reclamar. La nota de resolución es interna y no se envía: si
        // el motivo es otro, el admin tiene que contarlo aparte.
        $this->notifier->queue(
            $dataRequest->getRequesterEmail(),
            'Sobre tu solicitud en DocentRate',
            sprintf(
                "Hola:\n\nHemos revisado tu %s del %s y no la hemos podido atender. Suele ser porque no hemos podido comprobar la identidad de quien la envía.\n\nPuedes enviar otra desde la web con más información. Si no estás de acuerdo, también puedes reclamar ante la Agencia Española de Protección de Datos (www.aepd.es).",
                $dataRequest->getType()->label(),
                $dataRequest->getCreatedAt()->format('d/m/Y'),
            ),
        );
    }

    private function resolve(DataRequest $dataRequest, User $admin): void
    {
        if (DataRequestStatus::InReview !== $dataRequest->getStatus()) {
            throw new ConflictHttpException('Solo se puede resolver una solicitud en revisión (in_review).');
        }

        // Bloqueante legal (Art. 12.6 RGPD), para cualquier tipo: sin
        // acreditar que el solicitante es el sujeto de los datos, no hay
        // forma de saber si tiene derecho a lo que pide.
        if (null === $dataRequest->getIdentityVerifiedAt()) {
            throw new ConflictHttpException('No se puede resolver sin verificar antes la identidad del solicitante.');
        }

        $professor = $dataRequest->getProfessor();
        $withdraws = \in_array($dataRequest->getType(), [DataRequestType::Supresion, DataRequestType::Oposicion], true);
        if ($withdraws && null === $professor) {
            throw new ConflictHttpException('Asocia antes la ficha del docente: sin ella no se sabe qué hay que retirar.');
        }

        $dataRequest->setStatus(DataRequestStatus::Resolved)
            ->setResolvedBy($admin)
            ->setResolvedAt(new \DateTimeImmutable());

        $this->notifyResolved($dataRequest);

        if ($withdraws) {
            DataRequestType::Supresion === $dataRequest->getType()
                ? $this->applySupresion($professor, $dataRequest, $admin)
                : $this->applyOposicion($professor, $admin);
        }
    }

    private function notifyResolved(DataRequest $dataRequest): void
    {
        $this->notifier->queue(
            $dataRequest->getRequesterEmail(),
            'Hemos resuelto tu solicitud en DocentRate',
            sprintf(
                "Hola:\n\nHemos resuelto tu %s del %s. %s",
                $dataRequest->getType()->label(),
                $dataRequest->getCreatedAt()->format('d/m/Y'),
                match ($dataRequest->getType()) {
                    DataRequestType::Supresion => 'Hemos borrado tu nombre y tu ficha, junto con sus valoraciones, y nadie podrá volver a proponerla. También hemos borrado tus datos de contacto, así que este es el último mensaje que recibes sobre esto.',
                    DataRequestType::Oposicion => 'Tu ficha y sus valoraciones ya no son públicas, y no se admiten reseñas nuevas.',
                    DataRequestType::Rectificacion => 'Hemos corregido los datos que nos indicaste.',
                    DataRequestType::Acceso => 'Te enviamos la información que tenemos sobre ti en un correo aparte.',
                    DataRequestType::Replica => 'Hemos cerrado la petición con lo que hemos hablado contigo.',
                },
            ),
        );
    }

    /**
     * Art. 21 RGPD: la ficha deja de ser pública, y con ella sus vínculos y
     * reseñas (visibilidad calculada al leer). ProfessorModerationProcessor no
     * permite restaurarla.
     */
    private function applyOposicion(Professor $professor, User $admin): void
    {
        if (ProfessorStatus::Rejected !== $professor->getStatus()) {
            $professor->setStatus(ProfessorStatus::Hidden);
        }
        $professor->setNeedsReview(false);

        $this->catalogModerator->rejectPendingOf($professor);
        $this->reportCloser->closePendingOf($professor, ReportStatus::Resolved, $admin);
    }

    /**
     * Art. 17 RGPD (Sprint 5, I5.2): el soft-delete por sí solo no basta
     * (deja PII indefinidamente). Combina soft-delete + borrado del texto
     * libre + decremento del agregado — reutiliza exactamente el mismo
     * mecanismo de sprint 3 (Professor::removeReviewScore) que ya usa
     * cualquier soft-delete normal, no un "agregado congelado" aparte.
     *
     * El texto libre ya no vive en Review (sus campos description/tips
     * desaparecieron al pasar el formulario a puntuaciones + booleanos):
     * hoy la única prosa sobre el profesor está en ReviewComment, que no
     * tiene borrado lógico, así que se elimina de verdad. Sin esto la
     * supresión dejaba visibles los comentarios de las reseñas suprimidas
     * —justo el contenido con más PII de todo el recurso—.
     *
     * El barrido desactiva SoftDeleteFilter mientras dura: una supresión
     * tiene que alcanzar TODAS las reseñas del profesor, también las ya
     * borradas lógicamente. Con el filtro activo (lo enciende
     * SoftDeleteFilterListener en cada petición HTTP) esas reseñas ni
     * siquiera se ven aquí, y sus comentarios —que se listan por su propia
     * entidad, sin mirar el deleted_at de la reseña— seguirían siendo
     * públicos después de una supresión "completada".
     */
    private function applySupresion(Professor $professor, DataRequest $dataRequest, User $admin): void
    {
        $filters = $this->entityManager->getFilters();
        $filterWasEnabled = $filters->isEnabled('soft_delete');
        if ($filterWasEnabled) {
            $filters->disable('soft_delete');
        }

        try {
            $this->eraseReviewsOf($professor);
            $this->erasure->erase($professor, $dataRequest, $admin);
        } finally {
            if ($filterWasEnabled) {
                $filters->enable('soft_delete');
            }
        }
    }

    private function eraseReviewsOf(Professor $professor): void
    {
        $reviews = $this->reviewsOfProfessor($professor);

        foreach ($reviews as $review) {
            if (null === $review->getDeletedAt()) {
                $this->aggregate->removeIfCounted($review);
                $review->setDeletedAt(new \DateTime());
            }
        }

        foreach ($this->reviewComments->findByReviews($reviews) as $comment) {
            $this->entityManager->remove($comment);
        }
    }

    /**
     * @return list<Review>
     */
    private function reviewsOfProfessor(Professor $professor): array
    {
        return $this->reviews->createQueryBuilder('r')
            ->join('r.professorSubject', 'ps')
            ->andWhere('ps.professor = :professor')
            ->setParameter('professor', $professor)
            ->getQuery()
            ->getResult();
    }

    private function resolveProfessor(string $iri): ?Professor
    {
        $id = basename($iri);

        return Uuid::isValid($id) ? $this->professors->find(Uuid::fromString($id)) : null;
    }
}
