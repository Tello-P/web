<?php

namespace App\Service;

/**
 * Qué contenidos llevan el aviso público "Alguien ha denunciado este
 * contenido". Provisional: la implementación real llega con la rama de
 * denuncias, con esta misma firma.
 */
class ReportFlag
{
    /**
     * @param 'professor'|'subject'|'degree'|'review' $type
     * @param list<string>                            $ids  ids internos
     *
     * @return list<string> los que llevan el aviso
     */
    public function reportedIds(string $type, array $ids): array
    {
        return [];
    }
}
