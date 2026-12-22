<?php

namespace App\ApiResource;

use App\Enum\ReportReason;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Entrada pública de POST /reports, sin cuenta. Los objetivos llegan como IRI en
 * bruto (string) y los resuelve ReportProcessor. `honeypot` no se guarda nunca:
 * si llega relleno, la respuesta es la de siempre.
 */
final class ReportInput
{
    private const WITH_TEXT = [ReportReason::Illegal, ReportReason::Other];

    #[Assert\Length(max: 255)]
    public ?string $professor = null;

    #[Assert\Length(max: 255)]
    public ?string $subject = null;

    #[Assert\Length(max: 255)]
    public ?string $degree = null;

    /** Por publicId, el único identificador de una reseña que sale en público. */
    #[Assert\Length(max: 255)]
    public ?string $review = null;

    #[Assert\NotNull]
    public ?ReportReason $reason = null;

    /** Privado: solo lo lee un admin. */
    #[Assert\Length(max: 1000)]
    public ?string $reasonOtherText = null;

    /** Privado: solo para el acuse y para avisar de la decisión. */
    #[Assert\Email]
    #[Assert\Length(max: 180)]
    public ?string $contactEmail = null;

    /** Debe llegar vacío en una petición legítima. */
    public string $honeypot = '';

    #[Assert\Callback]
    public function validateExactlyOneTarget(ExecutionContextInterface $context): void
    {
        $targets = array_filter(
            [$this->professor, $this->subject, $this->degree, $this->review],
            static fn (?string $v) => null !== $v && '' !== $v,
        );

        if (1 !== \count($targets)) {
            $context->buildViolation('Una denuncia debe referirse exactamente a un elemento: docente, asignatura, grado o reseña.')
                ->atPath('professor')
                ->addViolation();
        }
    }

    #[Assert\Callback]
    public function validateRequiredByReason(ExecutionContextInterface $context): void
    {
        if (\in_array($this->reason, self::WITH_TEXT, true) && '' === trim($this->reasonOtherText ?? '')) {
            $context->buildViolation('Explica qué ocurre: sin eso no podemos revisarlo.')
                ->atPath('reasonOtherText')
                ->addViolation();
        }

        if (ReportReason::Illegal === $this->reason && '' === trim($this->contactEmail ?? '')) {
            $context->buildViolation('Para avisar de un contenido ilegal necesitamos un correo de contacto.')
                ->atPath('contactEmail')
                ->addViolation();
        }
    }
}
