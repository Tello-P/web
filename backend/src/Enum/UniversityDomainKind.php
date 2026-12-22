<?php

namespace App\Enum;

enum UniversityDomainKind: string
{
    case Student = 'student';
    case Alumni = 'alumni';
    // El personal docente no se registra: su vía es la página "Para docentes".
    case Staff = 'staff';

    public function canRegister(): bool
    {
        return self::Staff !== $this;
    }
}
