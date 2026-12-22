<?php

namespace App\Tests\Service;

use App\Service\AcademicYear;
use PHPUnit\Framework\TestCase;

final class AcademicYearTest extends TestCase
{
    public function testTheYearChangesInSeptember(): void
    {
        self::assertSame(2025, AcademicYear::current(new \DateTimeImmutable('2026-08-31')));
        self::assertSame(2026, AcademicYear::current(new \DateTimeImmutable('2026-09-01')));
        self::assertSame(2026, AcademicYear::current(new \DateTimeImmutable('2027-01-01')));
    }

    public function testFromTheCurrentYearToFiveBefore(): void
    {
        $now = new \DateTimeImmutable('2026-12-22');

        self::assertTrue(AcademicYear::isReviewable(2026, $now));
        self::assertTrue(AcademicYear::isReviewable(2021, $now));
        self::assertFalse(AcademicYear::isReviewable(2020, $now));
        self::assertFalse(AcademicYear::isReviewable(2027, $now));
    }
}
