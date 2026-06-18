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
 *
 * Deliberadamente NO excluye status Hidden (Sprint 4, I4.2): a diferencia de
 * un soft-delete, ocultar una Review es una acción de moderación reversible
 * — su autor sigue necesitando poder hacer PUT/DELETE sobre ella (el voter
 * EDIT/DELETE de ReviewVoter no mira el status), y esas operaciones
 * resuelven el objeto a través del mismo pipeline de lectura que aplica
 * este filtro global. Si este filtro excluyera también Hidden, el autor
 * quedaría bloqueado de borrar su propia reseña en cuanto un admin la
 * ocultase (probado y descartado durante la implementación: rompía
 * ProfessorModerationApiTest::testHideThenAuthorSoftDeleteDoesNotDoubleDecrementAggregate).
 * La exclusión de Hidden (y de Professor no-Published) para el público
 * vive en ReviewRepository::findAllVisible/findVisibleById en su lugar,
 * usadas solo por ReviewOutputProvider — no en este filtro global.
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
