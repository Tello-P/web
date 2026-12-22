<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\ProfessorSearchResult;
use App\Entity\ProfessorSubject;
use App\Entity\User;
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
 * Mismas reglas que CatalogVisibility, también para los nombres de asignatura y
 * grado que acompañan a cada resultado: un admin ve todo; el resto, lo publicado
 * y sus propias propuestas pendientes. Avisar de un duplicado que propuso otra
 * persona contaría su nombre antes de que nadie lo haya aprobado.
 *
 * @implements ProviderInterface<ProfessorSearchResult>
 */
final class ProfessorSearchProvider implements ProviderInterface
{
    private const WORD_SIM_THRESHOLD = 0.2;
    private const MAX_RESULTS = 10;
    /** La nota es pública: no cuenta los vínculos propios aún sin aprobar. */
    private const PUBLIC_PAIR = 'ps.status = :published AND s.status = :published AND d.status = :published';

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

        $user = $this->security->getUser();

        $rows = $this->connection->executeQuery(
            'SELECT
               p.id,
               p.full_name,
               p.status,
               word_similarity(unaccent(:name), unaccent(p.full_name)) AS sim,
               -- Mismo criterio que Professor::getRating(). Ninguna unión multiplica
               -- las filas de ps, así que se puede sumar directamente.
               SUM(ps.review_count) FILTER (WHERE ps.review_count >= :min_reviews AND '.self::PUBLIC_PAIR.')     AS review_count,
               SUM(ps.sum_score_global) FILTER (WHERE ps.review_count >= :min_reviews AND '.self::PUBLIC_PAIR.') AS sum_score,
               json_agg(DISTINCT u.acronym) FILTER (WHERE u.acronym IS NOT NULL) AS university_acronyms,
               json_agg(DISTINCT d.name) FILTER (WHERE d.name IS NOT NULL) AS degree_names,
               json_agg(DISTINCT s.name) FILTER (WHERE s.name IS NOT NULL) AS subject_names
             FROM professor p
             LEFT JOIN (professor_subject ps
                        JOIN subject s    ON s.id = ps.subject_id  AND '.self::visible('s').'
                        JOIN degree d     ON d.id = s.degree_id    AND '.self::visible('d').'
                        JOIN university u ON u.id = d.university_id)
                    ON ps.professor_id = p.id AND '.self::visible('ps').'
             WHERE (word_similarity(unaccent(:name), unaccent(p.full_name)) > :threshold
                OR unaccent(p.full_name) ILIKE unaccent(:pattern))
               AND '.self::visible('p').'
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
                'sees_all' => $this->security->isGranted('ROLE_ADMIN'),
                'user_id' => $user instanceof User ? (string) $user->getId() : null,
                'pending' => ProfessorStatus::Pending->value,
                'published' => ProfessorStatus::Published->value,
            ],
            [
                'name' => ParameterType::STRING,
                'threshold' => ParameterType::STRING,
                'pattern' => ParameterType::STRING,
                'limit' => ParameterType::INTEGER,
                'min_reviews' => ParameterType::INTEGER,
                'sees_all' => ParameterType::BOOLEAN,
                'user_id' => ParameterType::STRING,
                'pending' => ParameterType::STRING,
                'published' => ParameterType::STRING,
            ],
        )->fetchAllAssociative();

        return array_map(self::map(...), $rows);
    }

    private static function visible(string $alias): string
    {
        return sprintf('(:sees_all OR %1$s.status = :published OR (%1$s.status = :pending AND %1$s.created_by_id = :user_id))', $alias);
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

        $result->universityAcronyms = self::names($row['university_acronyms']);
        $result->degreeNames = self::names($row['degree_names']);
        $result->subjectNames = self::names($row['subject_names']);

        return $result;
    }

    /**
     * @return list<string>
     */
    private static function names(?string $json): array
    {
        /** @var list<string> $names */
        $names = json_decode($json ?? '[]', true, flags: \JSON_THROW_ON_ERROR);

        return $names;
    }
}
