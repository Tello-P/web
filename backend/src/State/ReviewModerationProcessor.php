<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\ReviewModerationInput;
use App\ApiResource\ReviewOutput;
use App\Entity\Review;
use App\Entity\User;
use App\Enum\ReportStatus;
use App\Enum\ReviewStatus;
use App\Repository\ReviewRepository;
use App\Service\Notifier;
use App\Service\ReportCloser;
use App\Service\ReviewAggregate;
use App\Service\ReviewOutputMapper;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Uid\Uuid;

/**
 * POST /reviews/{id}/moderate (Sprint 4, I4.2): hide/restore restringido a
 * ROLE_ADMIN. Usa $this->reviews->find() directo, sin trucos: el filtro
 * soft_delete solo excluye deleted_at (ver su comentario), nunca status —
 * así que encuentra a una Review Hidden con la misma normalidad que a una
 * Published, y restore funciona sin tener que deshabilitar nada. Si la
 * Review está soft-deleted, find() devuelve null por el propio filtro y
 * esto da 404, igual que ReviewProcessor::loadEditable.
 *
 * @implements ProcessorInterface<ReviewModerationInput, ReviewOutput>
 */
final class ReviewModerationProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ReviewRepository $reviews,
        private readonly ReviewOutputMapper $reviewOutput,
        private readonly ReviewAggregate $aggregate,
        private readonly ReportCloser $reportCloser,
        private readonly Notifier $notifier,
        private readonly Security $security,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ReviewOutput
    {
        $id = $uriVariables['id'] ?? null;
        $uuid = $id instanceof Uuid ? $id : (\is_string($id) && Uuid::isValid($id) ? Uuid::fromString($id) : null);
        $review = null !== $uuid ? $this->reviews->find($uuid) : null;

        if (null === $review) {
            throw new NotFoundHttpException();
        }

        return $this->moderate($review, $data);
    }

    private function moderate(Review $review, ReviewModerationInput $input): ReviewOutput
    {
        match ($input->action) {
            'hide' => $this->hide($review),
            'restore' => $this->restore($review),
            default => throw new ConflictHttpException('Acción de moderación desconocida.'),
        };

        $this->entityManager->flush();
        $this->notifier->send();

        return $this->reviewOutput->mapWithAuthor($review);
    }

    private function hide(Review $review): void
    {
        if (ReviewStatus::Published !== $review->getStatus()) {
            throw new ConflictHttpException('Solo se puede ocultar una reseña publicada.');
        }

        $this->aggregate->removeIfCounted($review);
        $review->setStatus(ReviewStatus::Hidden);

        // Ocultarla es dar la razón a quien la denunció. Se restaura desde las
        // reseñas del docente, no desde la cola.
        $admin = $this->security->getUser();
        \assert($admin instanceof User);
        $this->reportCloser->closePendingOf($review, ReportStatus::Resolved, $admin);
    }

    private function restore(Review $review): void
    {
        if (ReviewStatus::Hidden !== $review->getStatus()) {
            throw new ConflictHttpException('Solo se puede restaurar una reseña oculta.');
        }

        $review->setStatus(ReviewStatus::Published);
        $this->aggregate->addIfCounts($review);
    }
}
