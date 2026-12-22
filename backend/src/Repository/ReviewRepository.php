<?php

namespace App\Repository;

use App\Entity\ProfessorSubject;
use App\Entity\Review;
use App\Entity\User;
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
     * Deliberadamente NO usa findAllVisible/findVisibleById (Sprint 4,
     * I4.4): el guard del cooldown no debe depender del status del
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
     * Reviews públicamente visibles (Sprint 4, I4.2/I4.4): Published, no
     * borradas, y cuyo Professor está Published. El JOIN explícito hasta
     * Professor es necesario porque Review no lo joinea por defecto — un
     * filtro SQLFilter global no puede expresar esta condición (solo se
     * dispara sobre entidades que ya aparecen con alias en la query). El
     * status != Hidden de la propia Review tampoco vive en SoftDeleteFilter
     * a propósito: ese filtro es global e incondicional, y excluir Hidden
     * ahí bloquearía también las operaciones de escritura del propio autor
     * (PUT/DELETE) sobre una Review que un admin ocultó — ver el comentario
     * en SoftDeleteFilter.
     *
     * @return list<Review>
     */
    public function findAllVisible(int $limit, int $offset = 0): array
    {
        // Siempre acotado: sin LIMIT esto devolvía todas las reseñas
        // visibles de la base en cada GET /api/reviews anónimo, y encima
        // ReviewOutputProvider hacía después dos consultas de likes sobre
        // el conjunto entero. Barato de pedir, caro de servir.
        return $this->visibleQueryBuilder()
            ->orderBy('r.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->getQuery()
            ->getResult();
    }

    public function findVisibleById(Uuid $id): ?Review
    {
        return $this->visibleQueryBuilder()
            ->andWhere('r.id = :id')
            ->setParameter('id', $id)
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
        return $this->findVisibleById($publicId);
    }

    /**
     * GET /reviews?professor=<id> (Sprint 6, I6.1): la ficha de profesor del
     * frontend necesita las reviews de un profesor concreto, no el listado
     * completo que devolvía findAllVisible(). Reutiliza visibleQueryBuilder
     * para no duplicar las condiciones de visibilidad (status/baneo).
     *
     * @return list<Review>
     */
    public function findAllVisibleByProfessor(Uuid $professorId): array
    {
        $oneYearAgo = new \DateTimeImmutable('-1 year');

        return $this->visibleQueryBuilder()
            ->leftJoin(
                'App\Entity\ReviewLike',
                'rl',
                'WITH',
                'rl.review = r AND rl.createdAt >= :oneYearAgo',
            )
            ->addSelect('COUNT(rl.id) AS HIDDEN recentLikes')
            ->andWhere('p.id = :professorId')
            ->setParameter('professorId', $professorId)
            ->setParameter('oneYearAgo', $oneYearAgo)
            ->groupBy('r.id, ps.id, p.id, u.id')
            ->orderBy('recentLikes', 'DESC')
            ->addOrderBy('r.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    private function visibleQueryBuilder(): QueryBuilder
    {
        // u.isBanned = false (Sprint 5, I5.1): filtro de visibilidad pública
        // por query, reversible al desbanear — no toca status/deletedAt de
        // la Review (ver Review::$excludedFromAggregate). El JOIN a User es
        // obligatorio porque, a diferencia de Professor (siempre joineado
        // aquí ya), Review no lo trae por defecto.
        return $this->createQueryBuilder('r')
            ->join('r.professorSubject', 'ps')
            ->join('ps.professor', 'p')
            ->join('r.user', 'u')
            ->andWhere('r.status = :reviewStatus')
            ->andWhere('p.status = :professorStatus')
            ->andWhere('u.isBanned = false')
            ->setParameter('reviewStatus', ReviewStatus::Published)
            ->setParameter('professorStatus', ProfessorStatus::Published);
    }

    /**
     * Reviews de un usuario que SÍ cuentan hoy en el agregado de su
     * Professor (Sprint 5, I5.1): Published, todavía no excluidas por un
     * baneo anterior. UserBanProcessor las usa al banear — deliberadamente
     * NO mira el status del Professor (a diferencia de visibleQueryBuilder):
     * el agregado interno de un Professor Pending/Hidden también incluye
     * estas Reviews en sus contadores, aunque no sean visibles públicamente.
     *
     * @return list<Review>
     */
    public function findScoredByUser(User $user): array
    {
        return $this->createQueryBuilder('r')
            ->andWhere('r.user = :user')
            ->andWhere('r.status = :status')
            ->andWhere('r.excludedFromAggregate = false')
            ->setParameter('user', $user)
            ->setParameter('status', ReviewStatus::Published)
            ->getQuery()
            ->getResult();
    }

    /**
     * Inverso de findScoredByUser (Sprint 5, I5.1): las que un baneo previo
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
