<?php

namespace App\Doctrine\Extension;

use ApiPlatform\Doctrine\Orm\Extension\QueryCollectionExtensionInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use App\Entity\ReviewTag;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Restringe GET /review_tags (colección) a active=true para cualquiera que
 * no sea ROLE_ADMIN (Sprint 5, I5.3) — mismo patrón que
 * ProfessorVisibilityExtension (Sprint 4). El admin necesita ver también los
 * desactivados para poder reactivarlos; el catálogo que se ofrece al elegir
 * tags en una Review nunca debe incluir uno retirado.
 */
final class ReviewTagVisibilityExtension implements QueryCollectionExtensionInterface
{
    public function __construct(private readonly Security $security)
    {
    }

    public function applyToCollection(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, ?Operation $operation = null, array $context = []): void
    {
        if (ReviewTag::class !== $resourceClass || $this->security->isGranted('ROLE_ADMIN')) {
            return;
        }

        $alias = $queryBuilder->getRootAliases()[0];
        $queryBuilder->andWhere(sprintf('%s.active = true', $alias));
    }
}
