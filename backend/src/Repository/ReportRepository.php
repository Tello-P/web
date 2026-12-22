<?php

namespace App\Repository;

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
     * Denuncias pendientes, de más antigua a más reciente, para la cola.
     *
     * @return list<Report>
     */
    public function findPending(): array
    {
        return $this->findBy(['status' => ReportStatus::Pending], ['createdAt' => 'ASC', 'id' => 'ASC']);
    }

    /**
     * Baja de cuenta: el contacto que dejó en sus denuncias también es un dato
     * suyo.
     */
    public function forgetContactOf(User $reporter): void
    {
        foreach ($this->findBy(['reporter' => $reporter]) as $report) {
            $report->setContactEmail(null);
        }
    }
}
