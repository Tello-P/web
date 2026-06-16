<?php

namespace App\ApiResource;

use Symfony\Component\Serializer\Attribute\Groups;

/**
 * Contrato de salida de Review: blinda el anonimato del autor (solo
 * username, nunca email) y degrada la fecha a día (sin hora exacta).
 */
final class ReviewOutput
{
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
}
