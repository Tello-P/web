<?php

namespace App\Repository;

use App\Entity\Review;
use App\Entity\ReviewTag;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<ReviewTag>
 */
class ReviewTagRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ReviewTag::class);
    }

    /**
     * Etiquetas de varias reseñas en una sola consulta, para que el listado no
     * cargue la colección reseña a reseña.
     *
     * @param list<Uuid> $reviewIds
     *
     * @return array<string, list<array{id: string, name: string}>> reviewId → etiquetas por nombre
     */
    public function findByReviewIds(array $reviewIds): array
    {
        if ([] === $reviewIds) {
            return [];
        }

        /** @var list<array{rid: Uuid, tid: Uuid, name: string}> $rows */
        $rows = $this->getEntityManager()->createQueryBuilder()
            ->select('r.id AS rid, t.id AS tid, t.name AS name')
            ->from(Review::class, 'r')
            ->join('r.tags', 't')
            ->andWhere('r.id IN (:ids)')
            ->setParameter('ids', array_map(static fn (Uuid $id): string => $id->toRfc4122(), $reviewIds))
            ->orderBy('t.name', 'ASC')
            ->getQuery()
            ->getArrayResult();

        $map = [];
        foreach ($rows as $row) {
            $map[(string) $row['rid']][] = ['id' => (string) $row['tid'], 'name' => $row['name']];
        }

        return $map;
    }
}
