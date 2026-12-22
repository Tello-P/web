<?php

namespace App\ApiResource;

use App\Enum\DataRequestType;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Entrada pública de POST /data_requests (Sprint 5, I5.2). `honeypot` no se
 * persiste nunca (ver DataRequestProcessor): un bot que rellena un campo
 * oculto debe recibir la misma respuesta 2xx que un envío legítimo, sin
 * dejar rastro en BD — distinguirlo por código/cuerpo de respuesta le daría
 * al bot una señal para calibrar.
 *
 * $professor es la IRI en bruto (string), igual que en ReportInput: aquí
 * además es legítimamente null (el solicitante puede no saber/no poder
 * identificar la ficha exacta — ver la regla de "professor resuelto" en
 * DataRequestResolutionProcessor).
 */
final class DataRequestInput
{
    #[Assert\NotNull]
    public ?DataRequestType $type = null;

    #[Assert\NotBlank]
    #[Assert\Length(max: 200)]
    public string $requesterName = '';

    #[Assert\NotBlank]
    #[Assert\Email]
    #[Assert\Length(max: 180)]
    public string $requesterEmail = '';

    public ?string $professor = null;

    /** Contexto de la solicitud, o lo que se quiere contestar en una réplica. Privado. */
    #[Assert\Length(max: 2000)]
    public ?string $message = null;

    /** Campo honeypot: debe llegar vacío en una petición legítima. */
    public string $honeypot = '';
}
