<?php

namespace App\Doctrine\Extension;

use ApiPlatform\Doctrine\Orm\Extension\QueryCollectionExtensionInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use App\Entity\ReviewComment;
use App\Enum\ReviewStatus;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Saca del listado público los comentarios ocultados por moderación, igual
 * que ProfessorVisibilityExtension con los profesores no publicados.
 *
 * Solo la colección, no el item: el voter EDIT/DELETE resuelve el comentario
 * por el mismo pipeline de lectura, así que filtrar también el item dejaría
 * a su autor sin poder borrar un comentario suyo en cuanto un admin lo
 * ocultase — el mismo motivo por el que SoftDeleteFilter no mira el status
 * de las reseñas (ver su comentario).
 */
final class ReviewCommentVisibilityExtension implements QueryCollectionExtensionInterface
{
    public function __construct(private readonly Security $security)
    {
    }

    public function applyToCollection(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, ?Operation $operation = null, array $context = []): void
    {
        if (ReviewComment::class !== $resourceClass || $this->security->isGranted('ROLE_ADMIN')) {
            return;
        }

        $alias = $queryBuilder->getRootAliases()[0];
        $queryBuilder
            ->andWhere(sprintf('%s.status = :comment_visibility_status', $alias))
            ->setParameter('comment_visibility_status', ReviewStatus::Published);
    }
}
