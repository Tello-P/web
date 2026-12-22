<?php

namespace App\Repository;

use App\Entity\Degree;
use App\Entity\Subject;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Subject>
 */
class SubjectRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Subject::class);
    }

    /** Sin mirar acentos ni mayúsculas, y también entre lo pendiente y lo rechazado. */
    public function nameExists(string $name, Degree $degree): bool
    {
        return false !== $this->getEntityManager()->getConnection()->fetchOne(
            'SELECT 1 FROM subject WHERE degree_id = :parent AND lower(unaccent(name)) = lower(unaccent(:name)) LIMIT 1',
            ['parent' => (string) $degree->getId(), 'name' => trim($name)],
        );
    }
}
