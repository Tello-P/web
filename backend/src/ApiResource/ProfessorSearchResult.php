<?php

namespace App\ApiResource;

/**
 * Salida de GET /professors/search (Sprint 4, I4.3): no es un wrapper de
 * Professor, es su propio DTO porque `similarity` no es una propiedad de la
 * entidad, solo existe como columna calculada por pg_trgm en esta query.
 */
final class ProfessorSearchResult
{
    public string $id = '';
    public string $fullName = '';
    public string $status = '';
    public float $similarity = 0.0;
}
