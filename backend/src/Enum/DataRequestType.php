<?php

namespace App\Enum;

enum DataRequestType: string
{
    case Acceso = 'acceso';
    case Rectificacion = 'rectificacion';
    case Oposicion = 'oposicion';
    case Supresion = 'supresion';
    // No es un derecho del RGPD, pero sigue el mismo circuito porque también
    // exige acreditar quién la pide. Resolverla no publica nada.
    case Replica = 'replica';

    /** Para los correos: "tu …", "una …". */
    public function label(): string
    {
        return match ($this) {
            self::Acceso => 'solicitud de acceso',
            self::Rectificacion => 'solicitud de rectificación',
            self::Oposicion => 'solicitud de oposición',
            self::Supresion => 'solicitud de supresión',
            self::Replica => 'petición de réplica',
        };
    }
}
