<?php

namespace App\ApiResource;

use Symfony\Component\Serializer\Attribute\Groups;

/**
 * Salida del toggle de like (Sprint 3, I3.4). Deliberadamente solo `liked`:
 * ni user ni review aparecen aquí, y ReviewLike no tiene ningún operation de
 * lectura (ni GetCollection ni Get) — no existe ninguna vía para correlacionar
 * qué username dio like a qué reseña, el mismo cuidado de anonimato que el
 * resto del dominio.
 */
final class ReviewLikeStatus
{
    #[Groups(['review_like:read'])]
    public bool $liked = false;
}
