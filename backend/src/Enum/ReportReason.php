<?php

namespace App\Enum;

enum ReportReason: string
{
    case Spam = 'spam';
    case LenguajeInapropiado = 'lenguaje_inapropiado';
    case InformacionFalsa = 'informacion_falsa';
    case Otro = 'otro';
}
