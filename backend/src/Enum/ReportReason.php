<?php

namespace App\Enum;

enum ReportReason: string
{
    case Spam = 'spam';
    case NombreInapropiado = 'nombre_inapropiado';
    case NombreIncorrecto = 'nombre_incorrecto';
    case LenguajeInapropiado = 'lenguaje_inapropiado';
    case Otro = 'otro';
}
