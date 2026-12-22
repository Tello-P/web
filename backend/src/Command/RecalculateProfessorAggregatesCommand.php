<?php

namespace App\Command;

use App\Repository\ProfessorSubjectRepository;
use App\Service\ReviewAggregate;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Recalcula sum_score_global / review_count de cada ProfessorSubject a partir
 * de sus reseñas.
 *
 * El agregado se mantiene con sumas y restas incrementales desde los
 * processors de escritura (nunca con un listener de Doctrine, ver
 * UserBanProcessor), y eso significa que cualquier ruta que se olvidara de
 * una condición lo desviaba de forma permanente y silenciosa: es
 * exactamente lo que pasó con el doble decremento de las reseñas excluidas
 * por un baneo. La invariante ya está centralizada en ReviewAggregate, pero
 * los datos que se descuadraron antes siguen descuadrados, y no hay forma de
 * detectarlo desde la aplicación.
 *
 * Por defecto solo informa. Con --fix escribe los valores correctos.
 */
#[AsCommand(
    name: 'app:professors:recalculate-aggregates',
    description: 'Comprueba (y opcionalmente corrige) los agregados de puntuación de los profesores.',
)]
final class RecalculateProfessorAggregatesCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ProfessorSubjectRepository $professorSubjects,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('fix', null, InputOption::VALUE_NONE, 'Escribe los valores recalculados en vez de solo informar.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $fix = (bool) $input->getOption('fix');

        // Sin el filtro soft_delete (no se activa en consola, ver
        // SoftDeleteFilterListener) hay que excluir las borradas a mano.
        $rows = $this->entityManager->getConnection()->fetchAllAssociative(
            'SELECT r.professor_subject_id, SUM(r.score_global) AS sum_score, COUNT(r.id) AS review_count
               FROM review r
              WHERE '.ReviewAggregate::COUNTS_SQL.'
           GROUP BY r.professor_subject_id',
        );

        /** @var array<string, array{sum: int, count: int}> $expected */
        $expected = [];
        foreach ($rows as $row) {
            $expected[(string) $row['professor_subject_id']] = [
                'sum' => (int) $row['sum_score'],
                'count' => (int) $row['review_count'],
            ];
        }

        $drifted = 0;

        foreach ($this->professorSubjects->findAll() as $pair) {
            $id = (string) $pair->getId();
            $sum = $expected[$id]['sum'] ?? 0;
            $count = $expected[$id]['count'] ?? 0;

            if ($pair->getSumScoreGlobal() === $sum && $pair->getReviewCount() === $count) {
                continue;
            }

            ++$drifted;
            $io->writeln(sprintf(
                '<comment>%s / %s</comment> (%s): guardado suma=%d n=%d, real suma=%d n=%d',
                $pair->getProfessor()->getFullName(),
                $pair->getSubject()->getName(),
                $id,
                $pair->getSumScoreGlobal(),
                $pair->getReviewCount(),
                $sum,
                $count,
            ));

            if ($fix) {
                $pair->resetAggregate($sum, $count);
            }
        }

        if (0 === $drifted) {
            $io->success('Todos los agregados cuadran con las reseñas.');

            return Command::SUCCESS;
        }

        if (!$fix) {
            $io->warning(sprintf('%d asignatura(s) de docentes con el agregado descuadrado. Vuelve a ejecutar con --fix para corregirlos.', $drifted));

            return Command::FAILURE;
        }

        $this->entityManager->flush();
        $io->success(sprintf('%d agregado(s) corregido(s).', $drifted));

        return Command::SUCCESS;
    }
}
