<?php

namespace App\Doctrine\Extension;

use App\Entity\User;
use App\Enum\CatalogStatus;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Qué parte del catálogo ve quien hace la petición: un admin, todo; el resto, lo
 * publicado y lo que él mismo ha propuesto mientras siga pendiente. Vale igual
 * para docentes, grados, asignaturas y vínculos, y para listados, fichas e IRI
 * dentro de otra petición: lo que no se ve se comporta como si no existiera.
 */
final class CatalogVisibility
{
    public function __construct(private readonly Security $security)
    {
    }

    public function seesEverything(): bool
    {
        return $this->security->isGranted('ROLE_ADMIN');
    }

    public function restrict(QueryBuilder $queryBuilder, string ...$aliases): void
    {
        $user = $this->security->getUser();

        foreach ($aliases as $alias) {
            if (!$user instanceof User) {
                $queryBuilder->andWhere(sprintf('%s.status = :visibility_published', $alias));
                continue;
            }

            $queryBuilder->andWhere(sprintf(
                '(%1$s.status = :visibility_published OR (%1$s.status = :visibility_pending AND %1$s.createdBy = :visibility_user))',
                $alias,
            ));
            $queryBuilder->setParameter('visibility_pending', CatalogStatus::Pending->value)
                ->setParameter('visibility_user', $user->getId(), 'uuid');
        }

        // ProfessorStatus y CatalogStatus comparten estos dos valores.
        $queryBuilder->setParameter('visibility_published', CatalogStatus::Published->value);
    }
}
