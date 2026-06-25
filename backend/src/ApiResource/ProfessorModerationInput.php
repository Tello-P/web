<?php

namespace App\ApiResource;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Entrada de POST /professors/{id}/moderate (Sprint 4, I4.4): único campo
 * `action`, restringido a las cuatro transiciones conocidas de
 * ProfessorStatus. Si la transición no es válida para el status actual
 * (p. ej. approve sobre un Professor ya Published), ProfessorModerationProcessor
 * la rechaza con 409 — Assert\Choice aquí solo valida que el valor sea uno
 * de los conocidos, no que sea válido en ese momento.
 */
final class ProfessorModerationInput
{
    #[Assert\Choice(choices: ['approve', 'reject', 'hide', 'restore', 'dismiss'])]
    public string $action = '';
}
