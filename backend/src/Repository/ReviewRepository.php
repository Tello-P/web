<?php

namespace App\Repository;

use App\Entity\ProfessorSubject;
use App\Entity\Review;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Review>
 */
class ReviewRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Review::class);
    }

    /**
     * Busca la reseña existente para la terna [user, professorSubject] que
     * blinda la regla anti-spam (Sprint 3, I3.2). Pasa por el
     * SoftDeleteFilter como cualquier otra consulta de este repositorio: una
     * reseña borrada lógicamente no cuenta como "existente" a estos efectos.
     */
    public function findOneForPair(User $user, ProfessorSubject $professorSubject): ?Review
    {
        return $this->findOneBy([
            'user' => $user,
            'professorSubject' => $professorSubject,
        ]);
    }
}
