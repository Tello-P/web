<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\ReportResolutionInput;
use App\Entity\Professor;
use App\Entity\Report;
use App\Entity\Review;
use App\Entity\User;
use App\Enum\ProfessorStatus;
use App\Enum\ReportStatus;
use App\Enum\ReviewStatus;
use App\Repository\ReportRepository;
use App\Repository\ReviewRepository;
use App\Service\Notifier;
use App\Service\ReportCloser;
use App\Service\ReviewAggregate;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Uid\Uuid;

/**
 * POST /reports/{id}/resolve (Sprint 5, I5.1): 'uphold' oculta/rechaza el
 * contenido denunciado (Review -> Hidden, Professor -> Hidden/Rejected
 * según su estado actual) y resuelve el Report como resolved; 'dismiss' deja
 * el contenido intacto y lo marca dismissed.
 *
 * Idempotencia: solo se puede resolver un Report en estado pending (guard de
 * transición explícito, no solo "no resolver dos veces" — un dismissed o
 * resolved son estados terminales). El admin que resuelve puede ser el
 * mismo reporter (auto-resolución permitida en este sprint, ver el plan):
 * resolvedBy se registra igual, sin restricción adicional.
 *
 * @implements ProcessorInterface<ReportResolutionInput, Report>
 */
final class ReportResolutionProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ReportRepository $reports,
        private readonly ReviewRepository $reviews,
        private readonly Security $security,
        private readonly ReviewAggregate $aggregate,
        private readonly ReportCloser $reportCloser,
        private readonly Notifier $notifier,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Report
    {
        $id = $uriVariables['id'] ?? null;
        $uuid = $id instanceof Uuid ? $id : (\is_string($id) && Uuid::isValid($id) ? Uuid::fromString($id) : null);
        $report = null !== $uuid ? $this->reports->find($uuid) : null;

        if (null === $report) {
            throw new NotFoundHttpException();
        }

        if (ReportStatus::Pending !== $report->getStatus()) {
            throw new ConflictHttpException(sprintf('Este report ya está "%s", no se puede resolver de nuevo.', $report->getStatus()->value));
        }

        $admin = $this->security->getUser();
        \assert($admin instanceof User);

        $withdrawn = 'uphold' === $data->action ? $this->withdraw($report) : null;

        $report->setResolutionNote($data->resolutionNote);
        $this->reportCloser->close($report, 'dismiss' === $data->action ? ReportStatus::Dismissed : ReportStatus::Resolved, $admin);
        // Retirado el contenido, en sus otras denuncias ya no hay nada que decidir.
        if (null !== $withdrawn) {
            $this->reportCloser->closePendingOf($withdrawn, ReportStatus::Resolved, $admin);
        }

        $this->entityManager->flush();
        $this->notifier->send();

        return $report;
    }

    /** Lo que se ha retirado, o null si no había nada que retirar. */
    private function withdraw(Report $report): Professor|Review|null
    {
        if (null !== $report->getReview()) {
            // Si su autor ya la borró no hay nada que ocultar, y el filtro de
            // borrado lógico no la deja cargar: por eso se busca de nuevo.
            $review = $this->reviews->findOneBy(['id' => $report->getReview()->getId()]);
            if (null === $review || null !== $review->getDeletedAt()) {
                return null;
            }
            $this->hideReview($review);

            return $review;
        }

        if (null !== $report->getProfessor()) {
            $this->demoteProfessor($report->getProfessor());

            return $report->getProfessor();
        }

        // Subject y Degree: el admin decide a mano entre corregir los datos y
        // retirarlos (/subjects/{id}/moderate). Una errata no justifica quitarlos.
        return null;
    }

    /**
     * Resolver una denuncia sobre una Review ya oculta (moderada antes por
     * otra vía) no vuelve a tocar el agregado: la condición la decide
     * ReviewAggregate, igual que en la moderación directa.
     */
    private function hideReview(Review $review): void
    {
        if (ReviewStatus::Published !== $review->getStatus()) {
            return;
        }

        $this->aggregate->removeIfCounted($review);
        $review->setStatus(ReviewStatus::Hidden);
    }

    private function demoteProfessor(Professor $professor): void
    {
        $next = match ($professor->getStatus()) {
            ProfessorStatus::Pending => ProfessorStatus::Rejected,
            ProfessorStatus::Published => ProfessorStatus::Hidden,
            default => null,
        };

        if (null !== $next) {
            $professor->setStatus($next);
        }
    }
}
