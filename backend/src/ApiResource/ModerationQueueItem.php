<?php

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use App\State\ModerationQueueProvider;

/**
 * GET /admin/moderation (Sprint 5, I5.1): cola combinada que prioriza
 * contenido denunciado (Report pending) por encima de la cola normal de
 * Professor::Pending de sprint 4. No es un wrapper de Professor/Review:
 * mezcla dos entidades distintas bajo un contrato común (type+id), así que
 * necesita su propio DTO, igual que ProfessorSearchResult (I4.3).
 */
#[ApiResource(
    operations: [
        new GetCollection(
            uriTemplate: '/admin/moderation',
            paginationEnabled: false,
            provider: ModerationQueueProvider::class,
            security: "is_granted('ROLE_ADMIN')",
        ),
    ],
)]
final class ModerationQueueItem
{
    /** 'review' o 'professor'. */
    public string $type = '';

    public string $id = '';

    /** Resumen legible (full_name del Professor, o id+autor de la Review). */
    public string $summary = '';

    public string $status = '';

    /** true si hay al menos un Report pending sobre este contenido. */
    public bool $reported = false;
}
