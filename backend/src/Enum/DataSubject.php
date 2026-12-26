<?php

namespace App\Enum;

/** De quién son los datos de una solicitud: cambia cómo se acredita la identidad. */
enum DataSubject: string
{
    /** Docente con ficha. Confirma su correo y un admin acredita la identidad. */
    case Professor = 'professor';
    /** Quien tiene cuenta. La acredita la propia sesión. */
    case Account = 'account';
    /** Cualquier otra persona, por ejemplo quien denunció sin cuenta. */
    case Other = 'other';
}
