<?php

namespace App\Repository;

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
     * Resuelve y valida en una sola consulta los tags que llegan en
     * ReviewInput::tags (Sprint 5, I5.3): si algún id no existe o no está
     * activo, la lista resuelta viene incompleta y ReviewProcessor lo
     * detecta comparando tamaños — ver su comentario sobre el orden de
     * validación (tags antes de tocar agregados).
     *
     * @param list<Uuid> $ids
     *
     * @return list<ReviewTag>
     */
    public function findActiveByIds(array $ids): array
    {
        if ([] === $ids) {
            return [];
        }

        return $this->createQueryBuilder('t')
            ->andWhere('t.id IN (:ids)')
            ->andWhere('t.active = true')
            ->setParameter('ids', $ids)
            ->getQuery()
            ->getResult();
    }
}
