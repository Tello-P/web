<?php

namespace App\Repository;

use App\Entity\Degree;
use App\Entity\University;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Degree>
 */
class DegreeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Degree::class);
    }

    /** Sin mirar acentos ni mayúsculas, y también entre lo pendiente y lo rechazado. */
    public function nameExists(string $name, University $university): bool
    {
        return false !== $this->getEntityManager()->getConnection()->fetchOne(
            'SELECT 1 FROM degree WHERE university_id = :parent AND lower(unaccent(name)) = lower(unaccent(:name)) LIMIT 1',
            ['parent' => (string) $university->getId(), 'name' => trim($name)],
        );
    }
}
