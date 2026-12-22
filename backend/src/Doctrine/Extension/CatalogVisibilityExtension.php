<?php

namespace App\Doctrine\Extension;

use ApiPlatform\Doctrine\Orm\Extension\QueryCollectionExtensionInterface;
use ApiPlatform\Doctrine\Orm\Extension\QueryItemExtensionInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use App\Entity\Degree;
use App\Entity\ProfessorSubject;
use App\Entity\Subject;
use Doctrine\ORM\QueryBuilder;

/**
 * Grados, asignaturas y vínculos sin aprobar solo los ven su autor y los
 * admins. Se comprueba también el padre: una asignatura publicada de un grado
 * retirado, o el vínculo de un docente oculto, tampoco son públicos.
 */
final class CatalogVisibilityExtension implements QueryCollectionExtensionInterface, QueryItemExtensionInterface
{
    public function __construct(private readonly CatalogVisibility $visibility)
    {
    }

    public function applyToCollection(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, ?Operation $operation = null, array $context = []): void
    {
        $this->apply($queryBuilder, $queryNameGenerator, $resourceClass);
    }

    /**
     * @param array<string, mixed> $identifiers
     */
    public function applyToItem(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, array $identifiers, ?Operation $operation = null, array $context = []): void
    {
        $this->apply($queryBuilder, $queryNameGenerator, $resourceClass);
    }

    private function apply(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $names, string $resourceClass): void
    {
        if (!\in_array($resourceClass, [Degree::class, Subject::class, ProfessorSubject::class], true) || $this->visibility->seesEverything()) {
            return;
        }

        $root = $queryBuilder->getRootAliases()[0];
        $aliases = [$root];
        $subject = $root;

        if (ProfessorSubject::class === $resourceClass) {
            $professor = $names->generateJoinAlias('professor');
            $subject = $names->generateJoinAlias('subject');
            $queryBuilder->innerJoin($root.'.professor', $professor)->innerJoin($root.'.subject', $subject);
            array_push($aliases, $professor, $subject);
        }

        if (Degree::class !== $resourceClass) {
            $degree = $names->generateJoinAlias('degree');
            $queryBuilder->innerJoin($subject.'.degree', $degree);
            $aliases[] = $degree;
        }

        $this->visibility->restrict($queryBuilder, ...$aliases);
    }
}
