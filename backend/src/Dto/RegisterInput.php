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

    #[Assert\NotBlank]
    #[Assert\Length(min: 8)]
    public string $plainPassword = '';
}
