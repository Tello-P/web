<?php

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use App\State\ModerationQueueProvider;

/**
 * GET /admin/moderation: todo lo que espera la decisión de un admin, de tipos
 * distintos bajo un contrato común. El orden lo fija ModerationQueueProvider.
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
    /** professor, degree, subject, professor_subject, review o spike. */
    public string $type = '';

    /** Id interno, el que admite su operación de moderar. En spike, el del docente. */
    public string $id = '';

    public string $summary = '';

    /** Dónde encaja: universidad, grado, asignatura… */
    public string $context = '';

    public string $status = '';

    public bool $reported = false;

    /**
     * Denuncias pendientes, con el texto privado de quien denunció.
     *
     * @var list<array{id: string, reason: string, text: string|null, createdAt: string}>
     */
    public array $reports = [];

    /**
     * El docente del que trata, si trata de alguno.
     *
     * @var array{id: string, fullName: string}|null
     */
    public ?array $professor = null;

    /** El contenido de la reseña, para decidir sin salir de la cola. */
    public ?ReviewOutput $review = null;

    /**
     * Quién lo propuso, si no fue un admin.
     *
     * @var array{id: string}|null
     */
    public ?array $proposedBy = null;
}
