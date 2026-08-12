<?php

namespace App\Repository;

use App\Entity\Review;
use App\Entity\ReviewComment;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ReviewComment>
 */
class ReviewCommentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ReviewComment::class);
    }

    /**
     * Comentarios de un conjunto de reseñas (I5.2, supresión RGPD). Una sola
     * query en vez de una por reseña: una supresión toca todas las reseñas
     * del profesor a la vez.
     *
     * @param list<Review> $reviews
     *
     * @return list<ReviewComment>
     */
    public function findByReviews(array $reviews): array
    {
        if ([] === $reviews) {
            return [];
        }

        return $this->createQueryBuilder('c')
            ->andWhere('c.review IN (:reviews)')
            ->setParameter('reviews', $reviews)
            ->getQuery()
            ->getResult();
    }
}
