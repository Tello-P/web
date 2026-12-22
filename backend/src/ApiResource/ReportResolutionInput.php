<?php

namespace App\ApiResource;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Entrada de POST /reports/{id}/resolve (Sprint 5, I5.1). `action` decide
 * además qué pasa con el contenido denunciado: 'uphold' lo oculta/rechaza
 * (según sea Review o Professor) y marca el Report como resolved;
 * 'correct' da la razón sin retirar nada, para cuando el admin ya ha corregido
 * el dato; 'dismiss' deja el contenido intacto y marca el Report como dismissed.
 */
final class ReportResolutionInput
{
    #[Assert\Choice(choices: ['uphold', 'correct', 'dismiss'])]
    public string $action = '';

    public ?string $resolutionNote = null;
}
