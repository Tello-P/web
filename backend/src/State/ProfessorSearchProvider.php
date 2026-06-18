<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\ProfessorSearchResult;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Symfony\Component\HttpFoundation\Request;

/**
 * GET /professors/search?name=... (Sprint 4, I4.3): usa el índice GIN
 * trigram sobre professor.full_name creado en Sprint 2
 * (Version20260618101940) — su "uso real" pendiente, según el comentario
 * que dejó esa migración. DQL no soporta similarity() de pg_trgm, así que
 * esto es SQL nativo vía Connection::executeQuery(), no un repositorio
 * Doctrine.
 *
 * Deliberadamente NO filtra por status: el objetivo es avisar de
 * duplicados aunque el candidato esté Pending/Hidden/Rejected — un
 * Rejected es justo la señal más fuerte de "esto ya se intentó crear y se
 * rechazó".
 *
 * @implements ProviderInterface<ProfessorSearchResult>
 */
final class ProfessorSearchProvider implements ProviderInterface
{
    private const SIMILARITY_THRESHOLD = 0.3;
    private const MAX_RESULTS = 10;

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @param array<string, mixed> $uriVariables
     * @param array<string, mixed> $context
     *
     * @return list<ProfessorSearchResult>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        /** @var Request|null $request */
        $request = $context['request'] ?? null;
        $name = $request?->query->get('name');

        if (!\is_string($name)) {
            return [];
        }

        // Normalizado a NFC igual que Professor::setFullName (I4.1): sin
        // esto, una búsqueda con acentos en forma decompuesta no encuentra
        // un nombre guardado en forma compuesta, y viceversa.
        $name = trim(\Normalizer::normalize($name, \Normalizer::FORM_C) ?: $name);

        if ('' === $name) {
            return [];
        }

        $rows = $this->connection->executeQuery(
            'SELECT id, full_name, status, similarity(full_name, :name) AS sim
             FROM professor
             WHERE similarity(full_name, :name) > :threshold
             ORDER BY sim DESC
             LIMIT :limit',
            [
                'name' => $name,
                'threshold' => self::SIMILARITY_THRESHOLD,
                'limit' => self::MAX_RESULTS,
            ],
            [
                'name' => ParameterType::STRING,
                'threshold' => ParameterType::STRING,
                'limit' => ParameterType::INTEGER,
            ],
        )->fetchAllAssociative();

        return array_map(self::map(...), $rows);
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function map(array $row): ProfessorSearchResult
    {
        $result = new ProfessorSearchResult();
        $result->id = (string) $row['id'];
        $result->fullName = (string) $row['full_name'];
        $result->status = (string) $row['status'];
        $result->similarity = (float) $row['sim'];

        return $result;
    }
}
