<?php

namespace App\Doctrine\Extension;

use ApiPlatform\Doctrine\Orm\Extension\QueryCollectionExtensionInterface;
use ApiPlatform\Doctrine\Orm\Extension\QueryItemExtensionInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use App\Entity\Professor;
use App\Entity\ProfessorSubject;
use App\Enum\CatalogStatus;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\Uid\Uuid;

/**
 * Fuera de administración solo existen los docentes publicados y, para quien lo
 * propuso, el suyo mientras esté pendiente. Se aplica al listado, a la ficha y a
 * la resolución de IRI (vincular una asignatura, reseñar): oculto, rechazado,
 * suprimido o ajeno sin aprobar dan el mismo 404 que uno inexistente.
 *
 * Usa las extensiones de API Platform, no un Provider a mano: el WHERE se añade
 * antes del COUNT/LIMIT y la paginación sigue cuadrando.
 */
final class ProfessorVisibilityExtension implements QueryCollectionExtensionInterface, QueryItemExtensionInterface
{
    private const UNIVERSITY_FILTER = 'professorSubjects.subject.degree.university';

    public function __construct(private readonly CatalogVisibility $visibility)
    {
    }

    public function applyToCollection(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, ?Operation $operation = null, array $context = []): void
    {
        if (Professor::class !== $resourceClass || $this->visibility->seesEverything()) {
            return;
        }

        $this->visibility->restrict($queryBuilder, $queryBuilder->getRootAliases()[0]);

        // El filtro por universidad pasa por los vínculos: uno sin aprobar no
        // debe colocar a un docente publicado en otra universidad.
        $university = $context['filters'][self::UNIVERSITY_FILTER] ?? null;
        if (\is_string($university) && Uuid::isValid(basename($university))) {
            $queryBuilder
                ->andWhere(sprintf(
                    'EXISTS (SELECT 1 FROM %s vis_ps JOIN vis_ps.subject vis_s JOIN vis_s.degree vis_d WHERE vis_ps.professor = %s AND vis_d.university = :visibility_university AND vis_ps.status = :visibility_link AND vis_s.status = :visibility_link AND vis_d.status = :visibility_link)',
                    ProfessorSubject::class,
                    $queryBuilder->getRootAliases()[0],
                ))
                ->setParameter('visibility_university', Uuid::fromString(basename($university)), 'uuid')
                ->setParameter('visibility_link', CatalogStatus::Published->value);
        }
    }

    /**
     * @param array<string, mixed> $identifiers
     */
    public function applyToItem(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, array $identifiers, ?Operation $operation = null, array $context = []): void
    {
        if (Professor::class !== $resourceClass || $this->visibility->seesEverything()) {
            return;
        }

        $this->visibility->restrict($queryBuilder, $queryBuilder->getRootAliases()[0]);
    }
}
