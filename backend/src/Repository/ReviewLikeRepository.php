<?php

namespace App\Repository;

use App\Entity\Review;
use App\Entity\ReviewLike;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ReviewLike>
 */
class ReviewLikeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ReviewLike::class);
    }

    public function findOneForPair(Review $review, User $user): ?ReviewLike
    {
        return $this->findOneBy(['review' => $review, 'user' => $user]);
    }
}
