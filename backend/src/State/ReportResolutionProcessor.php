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
        private readonly Security $security,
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

        if ('uphold' === $data->action) {
            $this->applyContentAction($report);
            $report->setStatus(ReportStatus::Resolved);
        } else {
            $report->setStatus(ReportStatus::Dismissed);
        }

        $report->setResolutionNote($data->resolutionNote)
            ->setResolvedBy($admin)
            ->setResolvedAt(new \DateTimeImmutable());

        $this->entityManager->flush();

        return $report;
    }

    private function applyContentAction(Report $report): void
    {
        if (null !== $report->getReview()) {
            $this->hideReview($report->getReview());

            return;
        }

        if (null !== $report->getProfessor()) {
            $this->demoteProfessor($report->getProfessor());

            return;
        }

        // Subject, Degree y User no tienen estado automático gestionable aquí:
        // el admin edita o elimina manualmente desde CatalogView / gestión de usuarios.
    }

    /**
     * Mismo guard que ReviewModerationProcessor::hide (Sprint 4, I4.2): solo
     * decrementa el agregado si la Review estaba Published. Si ya estaba
     * Hidden (p. ej. moderada antes por otra vía), el report se resuelve
     * igual pero sin tocar el agregado dos veces.
     */
    private function hideReview(Review $review): void
    {
        if (ReviewStatus::Published !== $review->getStatus()) {
            return;
        }

        $review->setStatus(ReviewStatus::Hidden);
        $review->getProfessorSubject()->getProfessor()->removeReviewScore($review->getScoreGlobal());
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
