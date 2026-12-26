<?php

namespace App\ApiResource;

use App\Enum\DataRequestType;
use App\Enum\DataSubject;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Entrada pública de POST /data_requests. `honeypot` no se persiste nunca (ver
 * DataRequestProcessor): un bot que rellena un campo oculto recibe la misma
 * respuesta 2xx que un envío legítimo.
 *
 * $professor es la IRI en bruto. Puede faltar si no encuentra su ficha, pero
 * entonces $about tiene que decir de quién son los datos: sin eso la solicitud
 * no se podría atender.
 */
final class DataRequestInput
{
    #[Assert\NotNull]
    public ?DataRequestType $type = null;

    #[Assert\NotNull]
    public ?DataSubject $subject = null;

    /** Con cuenta, el nombre no se pide y el correo es el de la cuenta. */
    #[Assert\Length(max: 200)]
    public string $requesterName = '';

    #[Assert\Email]
    #[Assert\Length(max: 180)]
    public string $requesterEmail = '';

    public ?string $professor = null;

    /** Cómo encontrar sus datos: universidad y asignaturas, o qué relación tiene con la web. */
    #[Assert\Length(max: 500)]
    public ?string $about = null;

    /** Contexto de la solicitud, o lo que se quiere contestar en una réplica. Privado. */
    #[Assert\Length(max: 2000)]
    public ?string $message = null;

    /** Campo honeypot: debe llegar vacío en una petición legítima. */
    public string $honeypot = '';

    #[Assert\Callback]
    public function validateSubject(ExecutionContextInterface $context): void
    {
        $require = static function (string $field, ?string $value, string $message) use ($context): void {
            if ('' === trim($value ?? '')) {
                $context->buildViolation($message)->atPath($field)->addViolation();
            }
        };

        if (DataSubject::Account === $this->subject) {
            // Acceso y supresión los hace cada cual desde su cuenta, al momento.
            if (!\in_array($this->type, [null, DataRequestType::Rectificacion, DataRequestType::Oposicion], true)) {
                $context->buildViolation('Eso puedes hacerlo tú desde Mi cuenta.')->atPath('type')->addViolation();
            }
            $require('message', $this->message, 'Cuéntanos qué necesitas.');

            return;
        }

        $require('requesterName', $this->requesterName, 'Escribe tu nombre y apellidos.');
        $require('requesterEmail', $this->requesterEmail, 'Escribe un correo en el que podamos contestarte.');

        if (DataSubject::Other === $this->subject) {
            if (DataRequestType::Replica === $this->type) {
                $context->buildViolation('Solo puede responder el docente de la ficha.')->atPath('type')->addViolation();
            }
            $require('about', $this->about, 'Dinos qué relación tienes con la web, para poder encontrar tus datos.');
        } elseif ('' === trim($this->professor ?? '')) {
            $require('about', $this->about, 'Elige tu ficha, o dinos tu universidad y las asignaturas que das.');
        }
    }
}
