<?php

namespace App\Repository;

use App\Entity\ProfessorSubject;
use App\Entity\Review;
use App\Entity\ReviewLike;
use App\Entity\User;
use App\Enum\CatalogStatus;
use App\Enum\ProfessorStatus;
use App\Enum\ReviewStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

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
     * SoftDeleteFilter (solo deleted_at, ver su comentario): una reseña
     * borrada lógicamente no cuenta como "existente", pero una Hidden por
     * un admin (Sprint 4, I4.2) SÍ sigue contando — sigue siendo la reseña
     * más reciente del usuario para ese (professor, subject), el cooldown
     * de 30 días debe seguir aplicándole.
     *
     * Deliberadamente NO usa publicQueryBuilder (Sprint 4, I4.4): el guard del cooldown no debe depender del status del
     * Professor. Si lo hiciera, un Professor Pending/Hidden haría que su
     * propia Review "no se viera" para este guard, y un usuario podría
     * crear una segunda Review para el mismo par saltándose el cooldown.
     */
    public function findOneForPair(User $user, ProfessorSubject $professorSubject): ?Review
    {
        return $this->findOneBy([
            'user' => $user,
            'professorSubject' => $professorSubject,
        ]);
    }

    /**
     * ¿Borró el usuario una reseña que la moderación había ocultado? Desactiva
     * SoftDeleteFilter mientras consulta: con él activo esas filas no se ven.
     */
    public function hasDeletedHiddenForPair(User $user, ProfessorSubject $professorSubject): bool
    {
        $filters = $this->getEntityManager()->getFilters();
        $filterWasEnabled = $filters->isEnabled('soft_delete');
        if ($filterWasEnabled) {
            $filters->disable('soft_delete');
        }

        try {
            return (int) $this->createQueryBuilder('r')
                ->select('COUNT(r.id)')
                ->andWhere('r.user = :user')
                ->andWhere('r.professorSubject = :professorSubject')
                ->andWhere('r.status = :status')
                ->andWhere('r.deletedAt IS NOT NULL')
                ->setParameter('user', $user)
                ->setParameter('professorSubject', $professorSubject)
                ->setParameter('status', ReviewStatus::Hidden)
                ->getQuery()
                ->getSingleScalarResult() > 0;
        } finally {
            if ($filterWasEnabled) {
                $filters->enable('soft_delete');
            }
        }
    }

    /**
     * Página de reseñas públicas de un docente, de una de sus asignaturas o de
     * ambos. Primero las más útiles del último año y luego los cursos más
     * recientes, o al revés con $recentFirst (?sort=recent). El desempate es el publicId, que es aleatorio: ordenar por id o
     * por fecha diría cuál se escribió antes.
     *
     * @return array{list<Review>, int} [página, total]
     */
    public function findPublicPage(?Uuid $professorId, ?Uuid $professorSubjectId, int $limit, int $offset, bool $recentFirst = false): array
    {
        $qb = $this->publicQueryBuilder();
        if (null !== $professorId) {
            $qb->andWhere('p.id = :professorId')->setParameter('professorId', $professorId, 'uuid');
        }
        if (null !== $professorSubjectId) {
            $qb->andWhere('ps.id = :professorSubjectId')->setParameter('professorSubjectId', $professorSubjectId, 'uuid');
        }

        $total = (int) (clone $qb)->select('COUNT(r.id)')->getQuery()->getSingleScalarResult();

        /** @var list<Review> $reviews */
        $reviews = $qb
            ->addSelect('ps', 's')
            ->addSelect(sprintf('(SELECT COUNT(rl.id) FROM %s rl WHERE rl.review = r AND rl.createdAt >= :oneYearAgo) AS HIDDEN recentLikes', ReviewLike::class))
            ->setParameter('oneYearAgo', new \DateTimeImmutable('-1 year'))
            ->orderBy($recentFirst ? 'r.academicYear' : 'recentLikes', 'DESC')
            ->addOrderBy($recentFirst ? 'recentLikes' : 'r.academicYear', 'DESC')
            ->addOrderBy('r.publicId', 'ASC')
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->getQuery()
            ->getResult();

        return [$reviews, $total];
    }

    public function findPublicByPublicId(Uuid $publicId): ?Review
    {
        return $this->publicQueryBuilder()
            ->andWhere('r.publicId = :publicId')
            ->setParameter('publicId', $publicId, 'uuid')
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Docentes que han recibido al menos $minimum reseñas desde $since. Cuenta
     * también las borradas u ocultas después: lo que interesa es la avalancha.
     *
     * @return array<string, int> reseñas por id de docente
     */
    public function countRecentByProfessor(\DateTimeImmutable $since, int $minimum): array
    {
        /** @var array<string, int|string> $counts */
        $counts = $this->getEntityManager()->getConnection()->fetchAllKeyValue(
            'SELECT ps.professor_id, COUNT(*) FROM review r
               JOIN professor_subject ps ON ps.id = r.professor_subject_id
              WHERE r.created_at >= :since
              GROUP BY ps.professor_id HAVING COUNT(*) >= :minimum
              ORDER BY COUNT(*) DESC',
            ['since' => $since, 'minimum' => $minimum],
            ['since' => Types::DATETIME_IMMUTABLE],
        );

        return array_map(intval(...), $counts);
    }

    /**
     * Reseña que se puede denunciar: solo si es visible en público.
     */
    public function findReportable(Uuid $publicId): ?Review
    {
        return $this->findPublicByPublicId($publicId);
    }

    /**
     * Lo que puede ver cualquiera: reseñas que cuentan, de un docente, un vínculo,
     * una asignatura y un grado publicados, y de una pareja con bastantes reseñas que cuentan. El mínimo se comprueba
     * contando de verdad, no con ProfessorSubject::$reviewCount: un agregado
     * descuadrado no puede destapar una reseña suelta.
     */
    private function publicQueryBuilder(): QueryBuilder
    {
        return $this->createQueryBuilder('r')
            ->join('r.professorSubject', 'ps')
            ->join('ps.professor', 'p')
            ->join('ps.subject', 's')
            ->join('s.degree', 'd')
            ->andWhere(self::counting('r'))
            ->andWhere('p.status = :professorStatus')
            ->andWhere('ps.status = :catalogStatus AND s.status = :catalogStatus AND d.status = :catalogStatus')
            ->andWhere(sprintf('(SELECT COUNT(sibling.id) FROM %s sibling WHERE sibling.professorSubject = ps AND %s) >= :minReviews', Review::class, self::counting('sibling')))
            ->setParameter('published', ReviewStatus::Published)
            ->setParameter('professorStatus', ProfessorStatus::Published)
            ->setParameter('catalogStatus', CatalogStatus::Published)
            ->setParameter('minReviews', ProfessorSubject::MIN_PUBLIC_REVIEWS);
    }

    /** ReviewAggregate::counts() en DQL. Necesita el parámetro :published. */
    private static function counting(string $alias): string
    {
        return sprintf('%1$s.deletedAt IS NULL AND %1$s.status = :published AND %1$s.excludedFromAggregate = false', $alias);
    }

    /**
     * Las del usuario, de la editada más recientemente a la más antigua.
     *
     * @return list<Review>
     */
    public function findByAuthor(User $user): array
    {
        return $this->withContext()
            ->andWhere('r.user = :user')
            ->setParameter('user', $user)
            ->orderBy('r.updatedAt', 'DESC')
            ->addOrderBy('r.id', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Todas las no borradas de un docente, también ocultas y de cuentas
     * suspendidas: para la administración.
     *
     * @return list<Review>
     */
    public function findByProfessor(Uuid $professorId): array
    {
        return $this->withContext()
            ->addSelect('u')
            ->join('r.user', 'u')
            ->andWhere('p.id = :professorId')
            ->setParameter('professorId', $professorId, 'uuid')
            ->orderBy('r.createdAt', 'DESC')
            ->addOrderBy('r.id', 'DESC')
            ->getQuery()
            ->getResult();
    }

    private function withContext(): QueryBuilder
    {
        return $this->createQueryBuilder('r')
            ->addSelect('ps', 'p', 's')
            ->join('r.professorSubject', 'ps')
            ->join('ps.professor', 'p')
            ->join('ps.subject', 's')
            ->andWhere('r.deletedAt IS NULL');
    }

    /**
     * Cuántas reseñas no borradas tiene cada autor.
     *
     * @param list<User> $users
     *
     * @return array<string, int> id de usuario → reseñas
     */
    public function countByAuthors(array $users): array
    {
        if ([] === $users) {
            return [];
        }

        /** @var list<array{uid: string, total: int|string}> $rows */
        $rows = $this->createQueryBuilder('r')
            ->select('IDENTITY(r.user) AS uid, COUNT(r.id) AS total')
            ->andWhere('r.user IN (:users)')
            ->andWhere('r.deletedAt IS NULL')
            ->setParameter('users', $users)
            ->groupBy('r.user')
            ->getQuery()
            ->getArrayResult();

        $map = [];
        foreach ($rows as $row) {
            $map[(string) $row['uid']] = (int) $row['total'];
        }

        return $map;
    }

    /**
     * Las que UserBanProcessor tiene que excluir al suspender a un usuario. Sin
     * mirar el status de la reseña ni el de su docente.
     *
     * @return list<Review>
     */
    public function findNotExcludedByUser(User $user): array
    {
        return $this->createQueryBuilder('r')
            ->andWhere('r.user = :user')
            ->andWhere('r.excludedFromAggregate = false')
            ->setParameter('user', $user)
            ->getQuery()
            ->getResult();
    }

    /**
     * Inverso de findNotExcludedByUser (Sprint 5, I5.1): las que un baneo previo
     * excluyó, para que UserBanProcessor las reincorpore simétricamente al
     * desbanear.
     *
     * @return list<Review>
     */
    public function findExcludedByUserBan(User $user): array
    {
        return $this->createQueryBuilder('r')
            ->andWhere('r.user = :user')
            ->andWhere('r.excludedFromAggregate = true')
            ->setParameter('user', $user)
            ->getQuery()
            ->getResult();
    }
}
