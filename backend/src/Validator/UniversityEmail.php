<?php

namespace App\Validator;

use Symfony\Component\Validator\Constraint;

#[\Attribute]
class UniversityEmail extends Constraint
{
    public string $message = 'El correo debe ser de una universidad registrada.';
}
