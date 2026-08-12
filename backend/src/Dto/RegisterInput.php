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
    #[Assert\Length(min: 3, max: 50)]
    public string $username = '';

    // 12 caracteres y comprobación contra filtraciones conocidas: con 8 y
    // sin más criterio, "12345678" era una contraseña válida en un sitio
    // donde la cuenta da acceso a publicar sobre personas con nombre propio.
    #[Assert\NotBlank]
    #[Assert\Length(min: 12, minMessage: 'La contraseña debe tener al menos {{ limit }} caracteres.')]
    #[Assert\NotCompromisedPassword(message: 'Esta contraseña aparece en filtraciones conocidas; elige otra.')]
    public string $plainPassword = '';
}
