<?php

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use App\Entity\ProfessorSubject;
use App\State\ProfessorSummaryProvider;

/**
 * Cifras públicas de un docente. Por debajo de MIN_PUBLIC_REVIEWS, de una pareja
 * solo se dice cuántas reseñas tiene y cuántas faltan; y "overall" suma solo las
 * publicadas, para que restando no salga una reseña suelta.
 *
 * @phpstan-type Score array{average: float, distribution: list<int>}
 * @phpstan-type Scores array{global: Score, difficulty: Score, workload: Score}
 * @phpstan-type SubjectSummary array{
 *     professorSubject: string,
 *     subject: array{id: string, name: string, year: int},
 *     degree: array{id: string, name: string},
 *     university: array{id: string, name: string, acronym: string},
 *     reported: bool,
 *     reviewCount: int,
 *     missing: int,
 *     published: bool,
 *     scores: Scores|null,
 *     questions: list<array{key: string, yes: int, no: int}>|null,
 *     attendance: array{essential: int, counts: int, optional: int}|null,
 *     tags: list<array{id: string, name: string, count: int}>|null,
 *     academicYears: array{from: int, to: int}|null,
 *     reply: array{text: string, date: string}|null,
 * }
 */
#[ApiResource(
    operations: [
        new Get(uriTemplate: '/professors/{id}/summary', provider: ProfessorSummaryProvider::class),
    ],
    // Aquí null significa algo ("todavía no se enseña"), así que se envía.
    normalizationContext: ['skip_null_values' => false],
)]
final class ProfessorSummary
{
    #[ApiProperty(readable: false, identifier: true)]
    public string $id = '';

    public int $minReviews = ProfessorSubject::MIN_PUBLIC_REVIEWS;

    /** Aviso automático: el docente tiene una denuncia pendiente (ver ReportFlag). */
    public bool $reported = false;

    /** @var array{reviewCount: int, scores: array<string, mixed>}|null */
    public ?array $overall = null;

    /** @var list<array<string, mixed>> */
    public array $subjects = [];
}
