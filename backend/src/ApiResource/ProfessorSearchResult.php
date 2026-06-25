<?php

namespace App\ApiResource;

final class ProfessorSearchResult
{
    public string $id = '';
    public string $fullName = '';
    public string $status = '';
    public float $similarity = 0.0;

    /** @var list<string> */
    public array $universityAcronyms = [];

    /** @var list<string> */
    public array $degreeNames = [];

    /** @var list<string> */
    public array $subjectNames = [];
}
