<?php

namespace App\Enum;

enum DataRequestType: string
{
    case Acceso = 'acceso';
    case Rectificacion = 'rectificacion';
    case Oposicion = 'oposicion';
    case Supresion = 'supresion';
}
