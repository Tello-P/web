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
use App\Repository\DataRequestRepository;
use App\Repository\ProfessorRepository;
use App\Repository\ReviewCommentRepository;
use App\Repository\ReviewRepository;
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

        match ($data->action) {
            'move_to_in_review' => $this->moveToInReview($dataRequest),
            'verify_identity' => $this->verifyIdentity($dataRequest, $admin),
            'revert_to_pending' => $this->revertToPending($dataRequest),
            'reject' => $this->reject($dataRequest),
            'resolve' => $this->resolve($dataRequest),
            default => throw new ConflictHttpException(sprintf('Acción desconocida: "%s".', $data->action)),
        };

        // Una acción sin nota no debe borrar la que ya había.
        if (null !== $data->resolutionNote) {
            $dataRequest->setResolutionNote($data->resolutionNote);
        }

        $this->entityManager->flush();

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

    private function reject(DataRequest $dataRequest): void
    {
        if (!\in_array($dataRequest->getStatus(), [DataRequestStatus::Pending, DataRequestStatus::InReview], true)) {
            throw new ConflictHttpException('Solo se puede rechazar una solicitud pending o in_review.');
        }

        $dataRequest->setStatus(DataRequestStatus::Rejected)->setResolvedAt(new \DateTimeImmutable());
    }

    private function resolve(DataRequest $dataRequest): void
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

        if (DataRequestType::Supresion === $dataRequest->getType()) {
            $professor = $dataRequest->getProfessor();
            if (null === $professor) {
                throw new ConflictHttpException('Una supresión requiere un Professor asociado para saber qué anonimizar.');
            }

            $this->applySupresion($professor);
        }

        $dataRequest->setStatus(DataRequestStatus::Resolved)->setResolvedAt(new \DateTimeImmutable());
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
    private function applySupresion(Professor $professor): void
    {
        $filters = $this->entityManager->getFilters();
        $filterWasEnabled = $filters->isEnabled('soft_delete');
        if ($filterWasEnabled) {
            $filters->disable('soft_delete');
        }

        try {
            $this->eraseReviewsOf($professor);
        } finally {
            if ($filterWasEnabled) {
                $filters->enable('soft_delete');
            }
        }

        // Sin corchetes ni otros símbolos: Professor::$fullName tiene un
        // Assert\Regex restrictivo (Sprint 4, I4.1) que no los admite.
        $professor->setFullName('Datos suprimidos por solicitud RGPD');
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
