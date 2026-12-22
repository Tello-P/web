<?php

namespace App\Command;

use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Las tres cifras con las que se decide si el piloto funciona. Salen de contar
 * filas que ya existen: ni cookies, ni analítica, ni datos personales.
 */
#[AsCommand(
    name: 'app:pilot:metrics',
    description: 'Resume el piloto: parejas con reseñas suficientes, altas verificadas y altas con primera reseña.',
)]
final class PilotMetricsCommand extends Command
{
    private const MIN_REVIEWS = 5;

    private const PUBLISHED_PAIRS = "SELECT ps.id, COUNT(r.id) AS reviews
        FROM professor_subject ps
        JOIN professor p ON p.id = ps.professor_id AND p.status = 'published'
        JOIN subject s ON s.id = ps.subject_id AND s.status = 'published'
        JOIN degree d ON d.id = s.degree_id AND d.status = 'published'
        LEFT JOIN review r ON r.professor_subject_id = ps.id
             AND r.deleted_at IS NULL AND r.status = 'published' AND r.excluded_from_aggregate = false
        WHERE ps.status = 'published'
        GROUP BY ps.id";

    private const STUDENT = "u.is_verified AND u.deleted_at IS NULL AND u.roles::text NOT LIKE '%ROLE_ADMIN%'";

    public function __construct(private readonly Connection $connection)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $pairs = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM ('.self::PUBLISHED_PAIRS.') pairs');
        $enough = (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM ('.self::PUBLISHED_PAIRS.') pairs WHERE reviews >= :min',
            ['min' => self::MIN_REVIEWS],
        );
        $verified = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM app_user u WHERE '.self::STUDENT);
        // Cuenta también a quien después borró la reseña: llegó a publicar.
        $reviewers = (int) $this->connection->fetchOne('SELECT COUNT(*) FROM app_user u WHERE '.self::STUDENT.' AND EXISTS (SELECT 1 FROM review r WHERE r.user_id = u.id)');

        (new SymfonyStyle($input, $output))->table(['Métrica', 'Valor', '%'], [
            [sprintf('Parejas docente-asignatura publicadas con %d o más reseñas', self::MIN_REVIEWS), sprintf('%d de %d', $enough, $pairs), self::percent($enough, $pairs)],
            ['Altas verificadas', (string) $verified, ''],
            ['Altas con primera reseña', sprintf('%d de %d', $reviewers, $verified), self::percent($reviewers, $verified)],
        ]);

        return Command::SUCCESS;
    }

    private static function percent(int $part, int $total): string
    {
        return 0 === $total ? '—' : sprintf('%d %%', round(100 * $part / $total));
    }
}
