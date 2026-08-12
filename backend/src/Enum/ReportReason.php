<?php

namespace App\Enum;

enum ReportReason: string
{
    case Spam = 'spam';
    case NombreInapropiado = 'nombre_inapropiado';
    case NombreIncorrecto = 'nombre_incorrecto';
    // Vuelve al enum con los comentarios denunciables: es el único texto
    // libre que queda en el producto (las reseñas son puntuaciones y
    // booleanos), y "spam" u "otro" no describen bien un insulto.
    case LenguajeInapropiado = 'lenguaje_inapropiado';
    case Otro = 'otro';
}
