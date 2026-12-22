<?php

namespace App\Repository;

use App\Entity\UniversityDomain;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<UniversityDomain>
 */
class UniversityDomainRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, UniversityDomain::class);
    }

    public function findOneByEmail(string $email): ?UniversityDomain
    {
        $domain = substr((string) strrchr(User::normalizeEmail($email), '@'), 1);

        return '' !== $domain ? $this->findOneBy(['domain' => $domain]) : null;
    }
}
