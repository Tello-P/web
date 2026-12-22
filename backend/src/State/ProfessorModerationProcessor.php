<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\ProfessorModerationInput;
use App\Entity\Professor;
use App\Entity\User;
use App\Enum\ProfessorStatus;
use App\Enum\ReportStatus;
use App\Repository\DataRequestRepository;
use App\Repository\ProfessorRepository;
use App\Service\CatalogModerator;
use App\Service\Notifier;
use App\Service\ReportCloser;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Uid\Uuid;

/**
 * POST /professors/{id}/moderate (Sprint 4, I4.4): approve/reject/hide/
 * restore, restringido a ROLE_ADMIN. No toca sumScoreGlobal/reviewCount/
 * globalRatingCache: esos agregados ya reflejan las Reviews no-hidden y
 * no-deleted con independencia del status del Professor (Sprint 3 + I4.2),
 * así que cambiar el status del Professor no requiere recalcular nada.
 *
 * La visibilidad pública de las Reviews ligadas a este Professor (y del
 * propio Professor) no se cascada aquí tampoco: es una condición calculada
 * en tiempo de lectura (ver ReviewRepository::findAllVisible/
 * findVisibleById y ProfessorVisibilityExtension), no un campo mutado.
 *
 * @implements ProcessorInterface<ProfessorModerationInput, Professor>
 */
final class ProfessorModerationProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ProfessorRepository $professors,
        private readonly ReportCloser $reportCloser,
        private readonly Security $security,
        private readonly CatalogModerator $catalogModerator,
        private readonly DataRequestRepository $dataRequests,
        private readonly Notifier $notifier,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Professor
    {
        $id = $uriVariables['id'] ?? null;
        $uuid = $id instanceof Uuid ? $id : (\is_string($id) && Uuid::isValid($id) ? Uuid::fromString($id) : null);
        $professor = null !== $uuid ? $this->professors->find($uuid) : null;

        if (null === $professor) {
            throw new NotFoundHttpException();
        }

        $wasPending = ProfessorStatus::Pending === $professor->getStatus();
        $this->transition($professor, $data->action);

        if ('reject' === $data->action) {
            $this->catalogModerator->rejectPendingOf($professor);
        }
        if ($wasPending) {
            $this->catalogModerator->notifyAuthor($professor, 'approve' === $data->action);
        }

        // Confirmar o rechazar decide también sobre las denuncias: sin cerrarlas,
        // el profesor volvía a la cola una y otra vez. Ocultar no: es reversible
        // y debe seguir en la cola para poder restaurarlo.
        $reportStatus = match ($data->action) {
            'dismiss' => ReportStatus::Dismissed,
            'reject' => ReportStatus::Resolved,
            default => null,
        };
        if (null !== $reportStatus) {
            $admin = $this->security->getUser();
            \assert($admin instanceof User);
            $this->reportCloser->closePendingOf($professor, $reportStatus, $admin);
        }

        $this->entityManager->flush();
        $this->notifier->send();

        return $professor;
    }

    private function transition(Professor $professor, string $action): void
    {
        $current = $professor->getStatus();

        match (true) {
            // Flujo legacy (Pending): por compatibilidad con profesores
            // creados antes de la migración a Published-by-default.
            'approve' === $action && ProfessorStatus::Pending === $current => (function () use ($professor): void {
                $professor->setStatus(ProfessorStatus::Published);
                $professor->setNeedsReview(false);
            })(),
            'reject' === $action && ProfessorStatus::Pending === $current => (function () use ($professor): void {
                $professor->setStatus(ProfessorStatus::Rejected);
                $professor->setNeedsReview(false);
            })(),

            // Flujo nuevo (Published + needsReview=true): el admin confirma
            // que el profesor revisado está OK (queda Published, sale de la cola)
            // o lo rechaza (queda Rejected, sale de la cola).
            'dismiss' === $action && ProfessorStatus::Published === $current => (function () use ($professor): void {
                $professor->setNeedsReview(false);
            })(),
            'reject' === $action && ProfessorStatus::Published === $current => (function () use ($professor): void {
                $professor->setStatus(ProfessorStatus::Rejected);
                $professor->setNeedsReview(false);
            })(),

            // Acciones de moderación post-publicación (sin cambio).
            'hide' === $action && ProfessorStatus::Published === $current => (function () use ($professor): void {
                $professor->setStatus(ProfessorStatus::Hidden);
            })(),
            'restore' === $action && ProfessorStatus::Hidden === $current => (function () use ($professor): void {
                if ($this->dataRequests->hasResolvedOpposition($professor)) {
                    throw new ConflictHttpException('Este docente ejerció su derecho de oposición: su ficha no se puede volver a publicar.');
                }
                $professor->setStatus(ProfessorStatus::Published);
            })(),

            default => throw new ConflictHttpException(sprintf('No se puede aplicar la acción "%s" a un Professor en estado "%s".', $action, $current->value)),
        };
    }
}
