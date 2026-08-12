<?php

namespace App\Doctrine\Extension;

use ApiPlatform\Doctrine\Orm\Extension\QueryCollectionExtensionInterface;
use ApiPlatform\Doctrine\Orm\Extension\QueryItemExtensionInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use App\Entity\Professor;
use App\Enum\ProfessorStatus;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Restringe GET /professors (colección) a status=Published para cualquiera
 * que no sea ROLE_ADMIN (Sprint 4, I4.4). A diferencia de SoftDeleteFilter
 * (deliberadamente ciego al rol, ver su comentario), aquí el rol importa:
 * ROLE_ADMIN necesita ver Pending/Hidden/Rejected para la cola de
 * moderación; el listado público nunca debe surfacear un Professor no
 * aprobado, ni su agregado (que queda "stale" si el Professor se oculta/
 * rechaza después de acumular Reviews — ver ProfessorModerationProcessor).
 *
 * Deliberadamente SOLO QueryCollectionExtensionInterface, no
 * QueryItemExtensionInterface: GET /professors/{id} (item) sigue abierto a
 * cualquiera con el id. Filtrar también el item rompe la resolución de IRI
 * que ProfessorSubject y Review necesitan al referenciar un Professor recién
 * creado por su propio autor (todavía Pending) — un ROLE_USER tiene que
 * poder enlazar subjects/reviews a su propio Professor antes de que un
 * admin lo apruebe, y esa resolución de IRI pasa por el mismo pipeline de
 * lectura que un GET de item directo. El riesgo residual (alguien con el id
 * exacto puede ver el agregado de un Professor no-Published) ya existía
 * antes de Sprint 4 — no es una regresión, solo no se cierra del todo.
 *
 * Usa las extensiones nativas de Doctrine de API Platform en vez de un
 * Provider a mano: el WHERE se añade al QueryBuilder antes de que API
 * Platform ejecute COUNT/LIMIT/OFFSET, así que la paginación automática
 * sigue funcionando sin tratamiento especial (no hay aquí ningún JOIN a una
 * colección, solo un WHERE sobre la propia tabla professor, así que no
 * aplica el problema clásico de "Paginator + JOIN a colección").
 */
final class ProfessorVisibilityExtension implements QueryCollectionExtensionInterface, QueryItemExtensionInterface
{
    public function __construct(private readonly Security $security)
    {
    }

    public function applyToCollection(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, ?Operation $operation = null, array $context = []): void
    {
        if (Professor::class !== $resourceClass || $this->security->isGranted('ROLE_ADMIN')) {
            return;
        }

        $this->restrictToPublished($queryBuilder);
    }

    /**
     * @param array<string, mixed> $identifiers
     */
    public function applyToItem(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, array $identifiers, ?Operation $operation = null, array $context = []): void
    {
        // El item sí se filtra, pero solo para el público anónimo. Un
        // ROLE_USER conserva el acceso porque la resolución de IRI al crear
        // un ProfessorSubject o una Review sobre su propio profesor recién
        // propuesto (todavía Pending) pasa por este mismo pipeline: filtrarlo
        // para todos rompería el flujo de contribución.
        //
        // Lo que se cierra es el enlace directo: hasta ahora, un profesor
        // rechazado u ocultado por moderación seguía siendo visible para
        // cualquiera que tuviera su URL — justo el contenido que la
        // moderación había decidido retirar.
        if (Professor::class !== $resourceClass || $this->security->isGranted('ROLE_USER')) {
            return;
        }

        $this->restrictToPublished($queryBuilder);
    }

    private function restrictToPublished(QueryBuilder $queryBuilder): void
    {
        $alias = $queryBuilder->getRootAliases()[0];
        $queryBuilder
            ->andWhere(sprintf('%s.status = :professor_visibility_status', $alias))
            ->setParameter('professor_visibility_status', ProfessorStatus::Published);
    }
}
