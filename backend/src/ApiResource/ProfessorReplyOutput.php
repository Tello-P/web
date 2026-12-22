<?php

namespace App\ApiResource;

use App\Entity\ProfessorSubject;

/** Lo que se ve de una réplica: texto y día. Quién la publicó no sale nunca. */
final class ProfessorReplyOutput
{
    public function __construct(
        public readonly ?string $text = null,
        public readonly ?string $date = null,
    ) {
    }

    public static function of(ProfessorSubject $professorSubject): ?self
    {
        $text = $professorSubject->getReplyText();
        $publishedAt = $professorSubject->getReplyPublishedAt();

        return null !== $text && null !== $publishedAt ? new self($text, $publishedAt->format('Y-m-d')) : null;
    }
}
