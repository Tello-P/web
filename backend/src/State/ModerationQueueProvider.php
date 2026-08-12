<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\ModerationQueueItem;
use App\Entity\Professor;
use App\Entity\Review;
use App\Repository\ProfessorRepository;
use App\Repository\ReportRepository;
use App\Repository\ReviewRepository;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Symfony\Component\Uid\Uuid;

/**
 * GET /admin/moderation (Sprint 5, I5.1): lo denunciado (Report pending)
 * primero, seguido de la cola normal de Professor pendiente de revisión. No
 * usa el Paginator automático de API Platform (paginationEnabled: false en
 * ModerationQueueItem): es un array PHP plano construido a mano a partir de
 * dos fuentes distintas (Report + Professor), igual que ReviewOutputProvider
 * nunca pasó por el Paginator (ver su comentario).
 *
 * La parte de denuncias había desaparecido del provider —quedaban los
 * métodos del repositorio sin usar y el docblock describiendo un orden que
 * no existía—, así que un admin solo veía la cola de profesores nuevos y
 * tenía que ir a /api/reports para enterarse de lo denunciado. Que lo
 * denunciado vaya primero es justamente el criterio de la cola: es el
 * contenido que ya está publicado y molestando a alguien.
 *
 * @implements ProviderInterface<ModerationQueueItem>
 */
final class ModerationQueueProvider implements ProviderInterface
{
    public function __construct(
        private readonly ProfessorRepository $professors,
        private readonly ReviewRepository $reviews,
        private readonly ReportRepository $reports,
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
        $reportedProfessorIds = $this->reports->findProfessorIdsWithPendingReport();
        $reportedReviewIds = $this->reports->findReviewIdsWithPendingReport();

        $items = [];

        foreach ($this->findAll($this->professors, $reportedProfessorIds) as $professor) {
            $items[] = self::professorItem($professor, true);
        }

        foreach ($this->findAll($this->reviews, $reportedReviewIds) as $review) {
            $items[] = self::reviewItem($review);
        }

        // Cola normal detrás: profesores creados por usuarios y todavía sin
        // aprobar. Los que ya aparecen arriba por estar denunciados no se
        // repiten.
        foreach ($this->professors->findBy(['needsReview' => true]) as $professor) {
            if (\in_array((string) $professor->getId(), $reportedProfessorIds, true)) {
                continue;
            }

            $items[] = self::professorItem($professor, false);
        }

        return $items;
    }

    /**
     * @template T of object
     *
     * @param ServiceEntityRepository<T> $repository
     * @param list<string>               $ids
     *
     * @return list<T>
     */
    private function findAll(ServiceEntityRepository $repository, array $ids): array
    {
        if ([] === $ids) {
            return [];
        }

        $uuids = array_map(static fn (string $id): Uuid => Uuid::fromString($id), $ids);

        return $repository->findBy(['id' => $uuids]);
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

    private static function reviewItem(Review $review): ModerationQueueItem
    {
        $item = new ModerationQueueItem();
        $item->type = 'review';
        $item->id = (string) $review->getId();
        $item->summary = sprintf(
            'Reseña de %s sobre %s',
            $review->getUser()->getUsername(),
            $review->getProfessorSubject()->getProfessor()->getFullName(),
        );
        $item->status = $review->getStatus()->value;
        $item->reported = true;

        return $item;
    }
}
