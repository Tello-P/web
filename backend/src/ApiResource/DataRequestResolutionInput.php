<?php

namespace App\ApiResource;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Entrada de POST /data_requests/{id}/resolve (Sprint 5, I5.2). Una sola
 * acción por llamada — la matriz de transiciones completa (ver
 * DataRequestResolutionProcessor) decide qué transiciones son válidas desde
 * el estado actual, este Assert\Choice solo valida el vocabulario.
 *
 * `professorId` (IRI en bruto, igual que en ReportInput) permite al admin
 * asociar manualmente el Professor en in_review cuando llegó null en la
 * solicitud original — requisito para poder resolver como `supresion` (ver
 * la regla de "professor resuelto").
 */
final class DataRequestResolutionInput
{
    #[Assert\Choice(choices: ['move_to_in_review', 'resolve', 'reject', 'revert_to_pending', 'verify_identity'])]
    public string $action = '';

    public ?string $resolutionNote = null;

    public ?string $professorId = null;
}
