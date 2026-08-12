<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final class PasswordChangeInput
{
    #[Assert\NotBlank]
    public string $currentPassword = '';

    #[Assert\NotBlank]
    #[Assert\Length(min: 12, minMessage: 'La contraseña debe tener al menos {{ limit }} caracteres.')]
    #[Assert\NotCompromisedPassword(message: 'Esta contraseña aparece en filtraciones conocidas; elige otra.')]
    public string $newPassword = '';
}
