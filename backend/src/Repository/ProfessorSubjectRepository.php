<?php

namespace App\Repository;

use App\Entity\Professor;
use App\Entity\ProfessorSubject;
use App\Enum\CatalogStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ProfessorSubject>
 */
class ProfessorSubjectRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ProfessorSubject::class);
    }

    /**
     * Las parejas publicadas de un docente con su asignatura, grado y universidad en una
     * sola consulta.
     *
     * @return list<ProfessorSubject>
     */
    public function findWithCatalogue(Professor $professor): array
    {
        return $this->createQueryBuilder('ps')
            ->addSelect('s', 'd', 'u')
            ->join('ps.subject', 's')
            ->join('s.degree', 'd')
            ->join('d.university', 'u')
            ->andWhere('ps.professor = :professor')
            ->andWhere('ps.status = :published AND s.status = :published AND d.status = :published')
            ->setParameter('professor', $professor)
            ->setParameter('published', CatalogStatus::Published)
            ->orderBy('u.name')->addOrderBy('d.name')->addOrderBy('s.year')->addOrderBy('s.name')->addOrderBy('ps.id')
            ->getQuery()
            ->getResult();
    }
}
