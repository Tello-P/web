<?php

namespace App\Repository;

use App\Entity\DataRequest;
use App\Entity\Professor;
use App\Enum\DataRequestStatus;
use App\Enum\DataRequestType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<DataRequest>
 */
class DataRequestRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DataRequest::class);
    }

    public function hasResolvedOpposition(Professor $professor): bool
    {
        return null !== $this->findOneBy([
            'professor' => $professor,
            'type' => DataRequestType::Oposicion,
            'status' => DataRequestStatus::Resolved,
        ]);
    }
}
