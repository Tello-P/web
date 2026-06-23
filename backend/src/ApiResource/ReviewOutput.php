<?php

namespace App\ApiResource;

use Symfony\Component\Serializer\Attribute\Groups;

/**
 * Contrato de salida de Review: blinda el anonimato del autor (solo
 * username, nunca email) y degrada la fecha a día (sin hora exacta).
 */
final class ReviewOutput
{
    // El id de la propia Review (no identifica al usuario, ver username más
    // abajo). Necesario en Sprint 3 (I3.2): el 409 del cooldown apunta a
    // PUT /api/reviews/{id}, y sin esto un cliente que acaba de crear una
    // reseña no tendría forma de saber qué id editar/borrar después.
    #[Groups(['review:read'])]
    public string $id = '';

    #[Groups(['review:read'])]
    public string $username = '';

    #[Groups(['review:read'])]
    public int $scoreGlobal = 0;

    #[Groups(['review:read'])]
    public int $scoreEase = 0;

    #[Groups(['review:read'])]
    public int $scoreLearning = 0;

    #[Groups(['review:read'])]
    public string $description = '';

    #[Groups(['review:read'])]
    public string $tips = '';

    /** Fecha a día, formato Y-m-d — nunca hora exacta. */
    #[Groups(['review:read'])]
    public string $date = '';

    /**
     * Nombres del catálogo cerrado (Sprint 5, I5.3), no IDs.
     *
     * @var list<string>
     */
    #[Groups(['review:read'])]
    public array $tags = [];
}
