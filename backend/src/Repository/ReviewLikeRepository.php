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

    /**
     * @param list<string> $reviewIds UUIDs as strings
     *
     * @return array<string, int> reviewId → count
     */
    public function countsByReviewIds(array $reviewIds): array
    {
        if ([] === $reviewIds) {
            return [];
        }

        $rows = $this->createQueryBuilder('rl')
            ->select('IDENTITY(rl.review) AS rid, COUNT(rl.id) AS cnt')
            ->where('IDENTITY(rl.review) IN (:ids)')
            ->setParameter('ids', $reviewIds)
            ->groupBy('rl.review')
            ->getQuery()
            ->getResult();

        $map = [];
        foreach ($rows as $row) {
            $map[(string) $row['rid']] = (int) $row['cnt'];
        }

        return $map;
    }

    /**
     * @param list<string> $reviewIds UUIDs as strings
     *
     * @return array<string, bool> reviewId → liked
     */
    public function likedByUserForReviews(array $reviewIds, User $user): array
    {
        if ([] === $reviewIds) {
            return [];
        }

        $rows = $this->createQueryBuilder('rl')
            ->select('IDENTITY(rl.review) AS rid')
            ->where('IDENTITY(rl.review) IN (:ids)')
            ->andWhere('rl.user = :user')
            ->setParameter('ids', $reviewIds)
            ->setParameter('user', $user)
            ->getQuery()
            ->getResult();

        $map = [];
        foreach ($rows as $row) {
            $map[(string) $row['rid']] = true;
        }

        return $map;
    }
}
