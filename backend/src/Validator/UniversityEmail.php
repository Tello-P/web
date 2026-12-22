<?php

namespace App\Validator;

use Symfony\Component\Validator\Constraint;

#[\Attribute]
class UniversityEmail extends Constraint
{
    public string $message = 'El correo debe ser de una universidad registrada.';
    public string $staffMessage = 'Este correo es de personal docente, y las cuentas son solo para estudiantes. En la página «Para docentes» puedes pedir una réplica o ejercer tus derechos.';
}
