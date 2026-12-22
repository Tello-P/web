<?php

namespace App\Enum;

enum ReportReason: string
{
    case WrongData = 'wrong_data';
    case Inappropriate = 'inappropriate';
    // Aviso de contenido ilícito: exige explicación y un contacto.
    case Illegal = 'illegal';
    case Other = 'other';
}
