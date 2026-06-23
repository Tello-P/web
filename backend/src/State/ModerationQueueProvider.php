<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\ModerationQueueItem;
use App\Entity\Professor;
use App\Entity\Review;
use App\Enum\ProfessorStatus;
use App\Repository\ProfessorRepository;
use App\Repository\ReportRepository;
use App\Repository\ReviewRepository;
use Symfony\Component\Uid\Uuid;

/**
 * GET /admin/moderation (Sprint 5, I5.1): lo denunciado (Report pending)
 * primero, seguido de la cola normal de Professor::Pending de sprint 4. No
 * usa el Paginator automático de API Platform (paginationEnabled: false en
 * ModerationQueueItem): es un array PHP plano construido a mano a partir de
 * dos fuentes distintas (Report + Professor), igual que ReviewOutputProvider
 * nunca pasó por el Paginator (ver su comentario).
 *
 * @implements ProviderInterface<ModerationQueueItem>
 */
final class ModerationQueueProvider implements ProviderInterface
{
    public function __construct(
        private readonly ReportRepository $reports,
        private readonly ReviewRepository $reviews,
        private readonly ProfessorRepository $professors,
    ) {
    }

    /**
     * @param array<string, mixed> $uriVariables
     * @param array<string, mixed> $context
     *
     * @return list<ModerationQueueItem>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $reportedReviewIds = $this->reports->findReviewIdsWithPendingReport();
        $reportedProfessorIds = $this->reports->findProfessorIdsWithPendingReport();

        $items = [];

        foreach ($reportedReviewIds as $id) {
            $review = $this->reviews->find(Uuid::fromString($id));
            if (null !== $review) {
                $items[] = self::reviewItem($review, reported: true);
            }
        }

        foreach ($reportedProfessorIds as $id) {
            $professor = $this->professors->find(Uuid::fromString($id));
            if (null !== $professor) {
                $items[] = self::professorItem($professor, reported: true);
            }
        }

        foreach ($this->professors->findBy(['status' => ProfessorStatus::Pending]) as $professor) {
            if (\in_array((string) $professor->getId(), $reportedProfessorIds, true)) {
                continue; // ya añadido arriba, con reported=true
            }
            $items[] = self::professorItem($professor, reported: false);
        }

        return $items;
    }

    private static function reviewItem(Review $review, bool $reported): ModerationQueueItem
    {
        $item = new ModerationQueueItem();
        $item->type = 'review';
        $item->id = (string) $review->getId();
        $item->summary = sprintf('Review de %s', $review->getUser()->getUsername());
        $item->status = $review->getStatus()->value;
        $item->reported = $reported;

        return $item;
    }

    private static function professorItem(Professor $professor, bool $reported): ModerationQueueItem
    {
        $item = new ModerationQueueItem();
        $item->type = 'professor';
        $item->id = (string) $professor->getId();
        $item->summary = $professor->getFullName();
        $item->status = $professor->getStatus()->value;
        $item->reported = $reported;

        return $item;
    }
}
