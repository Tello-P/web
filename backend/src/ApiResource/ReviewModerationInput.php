<?php

namespace App\ApiResource;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Entrada de POST /reviews/{id}/moderate (Sprint 4, I4.2): único campo
 * `action`, restringido a las dos transiciones válidas de ReviewStatus.
 * Cualquier otra transición (p. ej. hide sobre una Review ya Hidden) la
 * rechaza ReviewModerationProcessor con 409, no este Assert\Choice — aquí
 * solo se valida que el valor sea uno de los conocidos.
 */
final class ReviewModerationInput
{
    #[Assert\Choice(choices: ['hide', 'restore'])]
    public string $action = '';
}
