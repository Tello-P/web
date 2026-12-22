<?php

namespace App\Enum;

/** Respuesta a "¿Hace falta ir a clase?". Sin contestar se guarda null. */
enum Attendance: string
{
    case Essential = 'essential';
    case Counts = 'counts';
    case Optional = 'optional';
}
