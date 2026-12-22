<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\ProfessorReplyOutput;
use App\ApiResource\ProfessorSummary;
use App\Entity\ProfessorSubject;
use App\Enum\ProfessorStatus;
use App\Repository\ProfessorRepository;
use App\Repository\ProfessorSubjectRepository;
use App\Service\ReportFlag;
use App\Service\ReviewAggregate;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

/**
 * GET /professors/{id}/summary. Las cifras se cuentan en la base y el mínimo de
 * reseñas se aplica en la propia consulta (HAVING): las de una pareja que no
 * llega no se leen siquiera.
 *
 * @phpstan-import-type Scores from ProfessorSummary
 * @phpstan-import-type SubjectSummary from ProfessorSummary
 *
 * @implements ProviderInterface<ProfessorSummary>
 */
final class ProfessorSummaryProvider implements ProviderInterface
{
    /** Clave pública => columna. El orden es el de la respuesta. */
    private const array SCORES = [
        'global' => 'score_global',
        'difficulty' => 'score_difficulty',
        'workload' => 'score_workload',
    ];

    /** Clave pública => columna. El orden es el de la respuesta. */
    private const array QUESTIONS = [
        'explainsWell' => 'explains_well',
        'accessible' => 'accessible',
        'gradesQuickly' => 'grades_quickly',
        'examMatchesClass' => 'exam_matches_class',
        'sharesSampleExams' => 'shares_sample_exams',
        'hasPartialExams' => 'has_partial_exams',
        'examIsTest' => 'exam_is_test',
        'wrongAnswerPenalty' => 'wrong_answer_penalty',
        'allowsMaterialInExam' => 'allows_material_in_exam',
        'hasRecordedClassesOrOnlineMaterial' => 'has_recorded_classes_or_online_material',
    ];

    private const array ATTENDANCE = ['essential', 'counts', 'optional'];

    public function __construct(
        private readonly ProfessorRepository $professors,
        private readonly ProfessorSubjectRepository $professorSubjects,
        private readonly Connection $connection,
        private readonly ReportFlag $reportFlag,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ?ProfessorSummary
    {
        $id = $uriVariables['id'] ?? null;
        $professor = $id instanceof Uuid || (\is_string($id) && Uuid::isValid($id)) ? $this->professors->find($id) : null;

        // También para administradores: es la vista pública, no la de moderación.
        if (null === $professor || ProfessorStatus::Published !== $professor->getStatus()) {
            return null;
        }

        $professorId = (string) $professor->getId();
        $pairs = $this->professorSubjects->findWithCatalogue($professor);
        $counts = $this->countsByPair($professorId);
        // Solo las parejas publicadas: la suma general no puede incluir otras.
        $public = array_flip(array_map(static fn (ProfessorSubject $pair): string => (string) $pair->getId(), $pairs));
        $figures = array_intersect_key($this->figuresByPair($professorId), $public);
        $tags = $this->tagsByPair(array_keys($figures));
        [$reportedSubjects, $reportedDegrees] = $this->reportedCatalogue($pairs);

        $summary = new ProfessorSummary();
        $summary->id = $professorId;
        $summary->reported = [] !== $this->reportFlag->reportedIds('professor', [$professorId]);
        $summary->overall = self::overall($figures);

        foreach ($pairs as $pair) {
            $pairId = (string) $pair->getId();
            $subject = $pair->getSubject();
            $degree = $subject->getDegree();
            $summary->subjects[] = self::subject(
                $pair,
                isset($reportedSubjects[(string) $subject->getId()]) || isset($reportedDegrees[(string) $degree->getId()]),
                $counts[$pairId] ?? 0,
                $figures[$pairId] ?? null,
                $tags[$pairId] ?? [],
            );
        }

        return $summary;
    }

    /**
     * @return array<string, int> id de la pareja → reseñas que cuentan
     */
    private function countsByPair(string $professorId): array
    {
        return array_map(intval(...), $this->connection->fetchAllKeyValue(
            'SELECT r.professor_subject_id, COUNT(*)
               FROM review r
               JOIN professor_subject ps ON ps.id = r.professor_subject_id
              WHERE ps.professor_id = :professor AND '.ReviewAggregate::COUNTS_SQL.'
           GROUP BY r.professor_subject_id',
            ['professor' => $professorId],
        ));
    }

    /**
     * Cifras de las parejas que llegan al mínimo, y solo de esas.
     *
     * @return array<string, array<string, int>> id de la pareja → columna → valor
     */
    private function figuresByPair(string $professorId): array
    {
        $columns = ['COUNT(*) AS total', 'MIN(r.academic_year) AS year_from', 'MAX(r.academic_year) AS year_to'];
        foreach (self::SCORES as $column) {
            for ($value = 1; $value <= 10; ++$value) {
                $columns[] = sprintf('COUNT(*) FILTER (WHERE r.%1$s = %2$d) AS %1$s_%2$d', $column, $value);
            }
        }
        foreach (self::QUESTIONS as $column) {
            $columns[] = sprintf('COUNT(*) FILTER (WHERE r.%1$s) AS %1$s_yes', $column);
            $columns[] = sprintf('COUNT(*) FILTER (WHERE NOT r.%1$s) AS %1$s_no', $column);
        }
        foreach (self::ATTENDANCE as $value) {
            $columns[] = sprintf("COUNT(*) FILTER (WHERE r.attendance = '%1\$s') AS attendance_%1\$s", $value);
        }

        $rows = $this->connection->fetchAllAssociativeIndexed(
            'SELECT r.professor_subject_id, '.implode(', ', $columns).'
               FROM review r
               JOIN professor_subject ps ON ps.id = r.professor_subject_id
              WHERE ps.professor_id = :professor AND '.ReviewAggregate::COUNTS_SQL.'
           GROUP BY r.professor_subject_id
             HAVING COUNT(*) >= :min',
            ['professor' => $professorId, 'min' => ProfessorSubject::MIN_PUBLIC_REVIEWS],
        );

        return array_map(static fn (array $row): array => array_map(intval(...), $row), $rows);
    }

    /**
     * @param list<string> $pairIds solo parejas que llegan al mínimo
     *
     * @return array<string, list<array{id: string, name: string, count: int}>>
     */
    private function tagsByPair(array $pairIds): array
    {
        if ([] === $pairIds) {
            return [];
        }

        $rows = $this->connection->fetchAllAssociative(
            'SELECT r.professor_subject_id, t.id, t.name, COUNT(*) AS total
               FROM review r
               JOIN review_tag_pivot rt ON rt.review_id = r.id
               JOIN review_tag t ON t.id = rt.review_tag_id
              WHERE r.professor_subject_id IN (:pairs) AND '.ReviewAggregate::COUNTS_SQL.'
           GROUP BY r.professor_subject_id, t.id, t.name
           ORDER BY total DESC, t.name',
            ['pairs' => $pairIds],
            ['pairs' => ArrayParameterType::STRING],
        );

        $map = [];
        foreach ($rows as $row) {
            $map[$row['professor_subject_id']][] = ['id' => $row['id'], 'name' => $row['name'], 'count' => (int) $row['total']];
        }

        return $map;
    }

    /**
     * @param list<ProfessorSubject> $pairs
     *
     * @return array{array<string, int>, array<string, int>} asignaturas y grados con aviso, por id
     */
    private function reportedCatalogue(array $pairs): array
    {
        if ([] === $pairs) {
            return [[], []];
        }

        $subjects = $degrees = [];
        foreach ($pairs as $pair) {
            $subjects[] = (string) $pair->getSubject()->getId();
            $degrees[] = (string) $pair->getSubject()->getDegree()->getId();
        }

        return [
            array_flip($this->reportFlag->reportedIds('subject', array_values(array_unique($subjects)))),
            array_flip($this->reportFlag->reportedIds('degree', array_values(array_unique($degrees)))),
        ];
    }

    /**
     * @param array<string, array<string, int>> $figures
     *
     * @return array{reviewCount: int, scores: Scores}|null
     */
    private static function overall(array $figures): ?array
    {
        if ([] === $figures) {
            return null;
        }

        $sum = [];
        foreach ($figures as $row) {
            foreach ($row as $column => $value) {
                $sum[$column] = ($sum[$column] ?? 0) + $value;
            }
        }

        return ['reviewCount' => $sum['total'], 'scores' => self::scores($sum)];
    }

    /**
     * @param array<string, int>|null                           $figures null si no llega al mínimo
     * @param list<array{id: string, name: string, count: int}> $tags
     *
     * @return SubjectSummary
     */
    private static function subject(ProfessorSubject $pair, bool $reported, int $reviewCount, ?array $figures, array $tags): array
    {
        $subject = $pair->getSubject();
        $degree = $subject->getDegree();
        $university = $degree->getUniversity();
        $reply = ProfessorReplyOutput::of($pair);

        $questions = $attendance = null;
        if (null !== $figures) {
            $questions = [];
            foreach (self::QUESTIONS as $key => $column) {
                $questions[] = ['key' => $key, 'yes' => $figures[$column.'_yes'], 'no' => $figures[$column.'_no']];
            }
            $attendance = [
                'essential' => $figures['attendance_essential'],
                'counts' => $figures['attendance_counts'],
                'optional' => $figures['attendance_optional'],
            ];
        }

        return [
            'professorSubject' => '/api/professor_subjects/'.$pair->getId(),
            'subject' => ['id' => (string) $subject->getId(), 'name' => $subject->getName(), 'year' => $subject->getYear()],
            'degree' => ['id' => (string) $degree->getId(), 'name' => $degree->getName()],
            'university' => ['id' => (string) $university->getId(), 'name' => $university->getName(), 'acronym' => $university->getAcronym()],
            'reported' => $reported,
            'reviewCount' => $figures['total'] ?? $reviewCount,
            'missing' => max(0, ProfessorSubject::MIN_PUBLIC_REVIEWS - $reviewCount),
            'published' => null !== $figures,
            'scores' => null !== $figures ? self::scores($figures) : null,
            'questions' => $questions,
            'attendance' => $attendance,
            'tags' => null !== $figures ? $tags : null,
            'academicYears' => null !== $figures ? ['from' => $figures['year_from'], 'to' => $figures['year_to']] : null,
            'reply' => null !== $reply?->text && null !== $reply->date ? ['text' => $reply->text, 'date' => $reply->date] : null,
        ];
    }

    /**
     * @param array<string, int> $figures
     *
     * @return Scores
     */
    private static function scores(array $figures): array
    {
        $scores = [];
        foreach (self::SCORES as $key => $column) {
            $distribution = [];
            $sum = 0;
            for ($value = 1; $value <= 10; ++$value) {
                $count = $figures[$column.'_'.$value];
                $distribution[] = $count;
                $sum += $value * $count;
            }
            $scores[$key] = ['average' => round($sum / $figures['total'], 1), 'distribution' => $distribution];
        }

        return $scores;
    }
}
