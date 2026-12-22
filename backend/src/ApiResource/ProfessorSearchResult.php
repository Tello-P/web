<?php

namespace App\ApiResource;

final class ProfessorSearchResult
{
    public string $id = '';
    public string $fullName = '';
    public string $status = '';
    public float $similarity = 0.0;

    /** @var array{average: float, reviewCount: int}|null Igual que Professor::getRating(). */
    public ?array $rating = null;

    /** @var list<string> */
    public array $universityAcronyms = [];

    /** @var list<string> */
    public array $degreeNames = [];

    /** @var list<string> */
    public array $subjectNames = [];
}
