<?php

namespace App\ApiResource;

use Symfony\Component\Validator\Constraints as Assert;

final class UserUpdateInput
{
    #[Assert\NotBlank]
    #[Assert\Length(min: 3, max: 30)]
    #[Assert\Regex(pattern: '/^[a-zA-Z0-9_.-]+$/', message: 'El nombre de usuario solo puede contener letras, números, guiones, puntos y guiones bajos.')]
    public ?string $username = null;
}
