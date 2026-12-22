<?php

namespace App\Service;

/** Cursos identificados por su año de inicio (2025 = 2025-26). Empiezan en septiembre. */
final class AcademicYear
{
    /** Cuántos cursos atrás se puede reseñar, además del actual. */
    public const int MAX_AGE = 5;

    private const int FIRST_MONTH = 9;

    public static function current(\DateTimeInterface $now = new \DateTimeImmutable()): int
    {
        return (int) $now->format('Y') - ((int) $now->format('n') < self::FIRST_MONTH ? 1 : 0);
    }

    public static function isReviewable(int $year, \DateTimeInterface $now = new \DateTimeImmutable()): bool
    {
        $current = self::current($now);

        return $year <= $current && $year >= $current - self::MAX_AGE;
    }
}
