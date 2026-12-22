<?php

namespace App\Dto;

use App\Validator\UniversityEmail;
use Symfony\Component\Validator\Constraints as Assert;

final class RegisterInput
{
    #[Assert\NotBlank]
    #[Assert\Email]
    #[UniversityEmail]
    public string $email = '';

    #[Assert\NotBlank]
    // Mismas reglas que al cambiarlo en ajustes (UserUpdateInput).
    #[Assert\Length(min: 3, max: 30)]
    #[Assert\Regex(pattern: '/^[a-zA-Z0-9_.-]+$/', message: 'El nombre de usuario solo puede contener letras, números, guiones, puntos y guiones bajos.')]
    public string $username = '';

    // 12 caracteres y comprobación contra filtraciones conocidas: con 8 y
    // sin más criterio, "12345678" era una contraseña válida en un sitio
    // donde la cuenta da acceso a publicar sobre personas con nombre propio.
    #[Assert\NotBlank]
    #[Assert\Length(min: 12, minMessage: 'La contraseña debe tener al menos {{ limit }} caracteres.')]
    #[Assert\NotCompromisedPassword(message: 'Esta contraseña aparece en filtraciones conocidas; elige otra.')]
    public string $plainPassword = '';
}
