<?php

namespace App\Service;

use App\Enum\ReportStatus;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;

/**
 * Aviso público "Alguien ha denunciado este contenido": único sitio que decide
 * qué contenido lo lleva. Hace falta una denuncia pendiente y que un admin no
 * haya desestimado otra del mismo contenido en los últimos 30 días; si no, quien
 * no acepta la decisión lo reactivaría denunciando otra vez.
 *
 * Sin final para poder sustituirla en los tests.
 *
 * Solo dice sí o no: ni quién, ni cuándo, ni cuántas, ni por qué.
 */
class ReportFlag
{
    private const COLUMNS = [
        'professor' => 'professor_id',
        'subject' => 'subject_id',
        'degree' => 'degree_id',
        'review' => 'review_id',
    ];
    private const QUIET_DAYS = 30;

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @param string       $type professor, subject, degree o review
     * @param list<string> $ids  ids internos
     *
     * @return list<string> los que llevan aviso
     */
    public function reportedIds(string $type, array $ids): array
    {
        $column = self::COLUMNS[$type] ?? throw new \InvalidArgumentException(sprintf('Tipo de contenido desconocido: "%s".', $type));

        if ([] === $ids) {
            return [];
        }

        $rows = $this->connection->fetchFirstColumn(
            sprintf(
                'SELECT %1$s FROM report WHERE %1$s IN (:ids) GROUP BY %1$s
                 HAVING bool_or(status = :pending)
                    AND NOT bool_or(status = :dismissed AND resolved_at > :since)',
                $column,
            ),
            [
                'ids' => $ids,
                'pending' => ReportStatus::Pending->value,
                'dismissed' => ReportStatus::Dismissed->value,
                'since' => new \DateTimeImmutable(sprintf('-%d days', self::QUIET_DAYS)),
            ],
            ['ids' => ArrayParameterType::STRING, 'since' => Types::DATETIME_IMMUTABLE],
        );

        return array_map(strval(...), $rows);
    }
}
