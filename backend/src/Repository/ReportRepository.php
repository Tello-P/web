<?php

namespace App\Repository;

use App\Entity\Professor;
use App\Entity\Report;
use App\Entity\User;
use App\Enum\ReportStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Report>
 */
class ReportRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Report::class);
    }

    /**
     * Reviews con al menos un Report pendiente (Sprint 5, I5.1), para el
     * State Provider de /admin/moderation. Devuelve IDs, no entidades: el
     * provider del queue solo necesita identificar qué contenido está
     * denunciado, la prioridad se calcula ahí mismo.
     *
     * @return list<string>
     */
    public function findReviewIdsWithPendingReport(): array
    {
        $rows = $this->createQueryBuilder('rep')
            ->select('r.id')
            ->join('rep.review', 'r')
            ->andWhere('rep.status = :status')
            ->setParameter('status', ReportStatus::Pending)
            ->getQuery()
            ->getScalarResult();

        return array_values(array_map(static fn (array $row): string => (string) $row['id'], $rows));
    }

    /**
     * Cierra las denuncias pendientes de un profesor tras decidir sobre él. No
     * hace flush: viaja en la misma transacción que la decisión.
     */
    public function closePendingOf(Professor $professor, ReportStatus $status, User $admin): void
    {
        foreach ($this->findBy(['professor' => $professor, 'status' => ReportStatus::Pending]) as $report) {
            $report->setStatus($status)
                ->setResolvedBy($admin)
                ->setResolvedAt(new \DateTimeImmutable());
        }
    }

    /**
     * @return list<string>
     */
    public function findProfessorIdsWithPendingReport(): array
    {
        $rows = $this->createQueryBuilder('rep')
            ->select('p.id')
            ->join('rep.professor', 'p')
            ->andWhere('rep.status = :status')
            ->setParameter('status', ReportStatus::Pending)
            ->getQuery()
            ->getScalarResult();

        return array_values(array_map(static fn (array $row): string => (string) $row['id'], $rows));
    }
}
