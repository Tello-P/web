<?php

namespace App\Doctrine\Filter;

use App\Entity\Review;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Query\Filter\SQLFilter;

/**
 * Excluye las Review con deleted_at no nulo de cualquier SELECT (Sprint 3,
 * I3.1). Solo se aplica a Review: otras entidades no tienen la columna.
 * Habilitado por el listener de kernel.request (App\EventListener\
 * SoftDeleteFilterListener) para tráfico HTTP normal; comandos de consola y
 * migraciones NO lo activan (no se quiere ocultar filas en mantenimiento).
 */
final class SoftDeleteFilter extends SQLFilter
{
    public function addFilterConstraint(ClassMetadata $targetEntity, string $targetTableAlias): string
    {
        if (Review::class !== $targetEntity->getName()) {
            return '';
        }

        return sprintf('%s.deleted_at IS NULL', $targetTableAlias);
    }
}
