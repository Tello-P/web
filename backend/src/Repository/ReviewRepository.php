<?php

namespace App\Repository;

use App\Entity\ProfessorSubject;
use App\Entity\Review;
use App\Entity\User;
use App\Enum\ProfessorStatus;
use App\Enum\ReviewStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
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
    public function findAllVisible(): array
    {
        return $this->visibleQueryBuilder()->getQuery()->getResult();
    }

    public function findVisibleById(Uuid $id): ?Review
    {
        return $this->visibleQueryBuilder()
            ->andWhere('r.id = :id')
            ->setParameter('id', $id)
            ->getQuery()
            ->getOneOrNullResult();
    }

    private function visibleQueryBuilder(): QueryBuilder
    {
        return $this->createQueryBuilder('r')
            ->join('r.professorSubject', 'ps')
            ->join('ps.professor', 'p')
            ->andWhere('r.status = :reviewStatus')
            ->andWhere('p.status = :professorStatus')
            ->setParameter('reviewStatus', ReviewStatus::Published)
            ->setParameter('professorStatus', ProfessorStatus::Published);
    }
}
