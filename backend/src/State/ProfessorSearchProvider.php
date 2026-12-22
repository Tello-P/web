<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\ProfessorSearchResult;
use App\Entity\ProfessorSubject;
use App\Enum\ProfessorStatus;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;

/**
 * GET /professors/search?name=... (Sprint 4, I4.3): usa el índice GIN
 * trigram sobre professor.full_name creado en Sprint 2
 * (Version20260618101940) — su "uso real" pendiente, según el comentario
 * que dejó esa migración. DQL no soporta similarity() de pg_trgm, así que
 * esto es SQL nativo vía Connection::executeQuery(), no un repositorio
 * Doctrine.
 *
 * Con sesión NO filtra por status: el objetivo es avisar de duplicados
 * aunque el candidato esté Pending/Hidden/Rejected — un Rejected es justo la
 * señal más fuerte de "esto ya se intentó crear y se rechazó". Un anónimo no
 * puede crear profesores, así que solo ve los publicados: el nombre de una
 * persona no es público hasta que lo aprueba un administrador.
 *
 * @implements ProviderInterface<ProfessorSearchResult>
 */
final class ProfessorSearchProvider implements ProviderInterface
{
    private const WORD_SIM_THRESHOLD = 0.2;
    private const MAX_RESULTS = 10;

    public function __construct(
        private readonly Connection $connection,
        private readonly Security $security,
    ) {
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
            'SELECT
               p.id,
               p.full_name,
               p.status,
               word_similarity(unaccent(:name), unaccent(p.full_name)) AS sim,
               -- Mismo criterio que Professor::getRating(). Ninguna unión multiplica
               -- las filas de ps, así que se puede sumar directamente.
               SUM(ps.review_count) FILTER (WHERE ps.review_count >= :min_reviews)     AS review_count,
               SUM(ps.sum_score_global) FILTER (WHERE ps.review_count >= :min_reviews) AS sum_score,
               array_remove(array_agg(DISTINCT u.acronym), NULL) AS university_acronyms,
               array_remove(array_agg(DISTINCT d.name), NULL)    AS degree_names,
               array_remove(array_agg(DISTINCT s.name), NULL)    AS subject_names
             FROM professor p
             LEFT JOIN professor_subject ps ON ps.professor_id = p.id
             LEFT JOIN subject s            ON s.id = ps.subject_id
             LEFT JOIN degree d             ON d.id = s.degree_id
             LEFT JOIN university u         ON u.id = d.university_id
             WHERE (word_similarity(unaccent(:name), unaccent(p.full_name)) > :threshold
                OR unaccent(p.full_name) ILIKE unaccent(:pattern))
               AND (:all_statuses OR p.status = :published)
             GROUP BY p.id, p.full_name, p.status
             ORDER BY
               (unaccent(p.full_name) ILIKE unaccent(:pattern)) DESC,
               sim DESC
             LIMIT :limit',
            [
                'name' => $name,
                'threshold' => self::WORD_SIM_THRESHOLD,
                'pattern' => '%'.$name.'%',
                'limit' => self::MAX_RESULTS,
                'min_reviews' => ProfessorSubject::MIN_PUBLIC_REVIEWS,
                'all_statuses' => $this->security->isGranted('ROLE_USER'),
                'published' => ProfessorStatus::Published->value,
            ],
            [
                'name' => ParameterType::STRING,
                'threshold' => ParameterType::STRING,
                'pattern' => ParameterType::STRING,
                'limit' => ParameterType::INTEGER,
                'min_reviews' => ParameterType::INTEGER,
                'all_statuses' => ParameterType::BOOLEAN,
                'published' => ParameterType::STRING,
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

        $reviewCount = (int) $row['review_count'];
        if ($reviewCount > 0 && ProfessorStatus::Published->value === $result->status) {
            $result->rating = ['average' => round((int) $row['sum_score'] / $reviewCount, 1), 'reviewCount' => $reviewCount];
        }

        // PostgreSQL devuelve los arrays como "{val1,val2}" — los parseamos
        // en PHP para no añadir una dependencia de extensión DBAL.
        $result->universityAcronyms = self::parsePgArray((string) ($row['university_acronyms'] ?? '{}'));
        $result->degreeNames = self::parsePgArray((string) ($row['degree_names'] ?? '{}'));
        $result->subjectNames = self::parsePgArray((string) ($row['subject_names'] ?? '{}'));

        return $result;
    }

    /**
     * Convierte la representación textual de un array PostgreSQL ("{a,b,c}")
     * en un array PHP. Solo maneja el caso simple (sin comas dentro de valores).
     *
     * @return list<string>
     */
    private static function parsePgArray(string $raw): array
    {
        $raw = trim($raw, '{}');
        if ('' === $raw) {
            return [];
        }

        return array_values(array_filter(array_map('trim', explode(',', $raw))));
    }
}
