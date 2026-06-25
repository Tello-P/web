<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\ModerationQueueItem;
use App\Entity\Professor;
use App\Repository\ProfessorRepository;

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
        $items = [];

        foreach ($this->professors->findBy(['needsReview' => true]) as $professor) {
            $items[] = self::professorItem($professor);
        }

        return $items;
    }

    private static function professorItem(Professor $professor): ModerationQueueItem
    {
        $item = new ModerationQueueItem();
        $item->type = 'professor';
        $item->id = (string) $professor->getId();
        $item->summary = $professor->getFullName();
        $item->status = $professor->getStatus()->value;
        $item->reported = false;

        return $item;
    }
}
