<?php

namespace App\ApiResource;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Entrada de POST /{degrees|subjects|professor_subjects}/{id}/moderate.
 */
final class CatalogModerationInput
{
    #[Assert\NotBlank]
    #[Assert\Choice(choices: ['approve', 'reject'])]
    public string $action = '';
}
