<?php

namespace App\ApiResource;

use App\Enum\ReportReason;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Entrada de POST /reports (Sprint 5, I5.1). $review/$professor son IRIs en
 * bruto (string), no las entidades — mismo motivo que ReviewCommentInput:
 * Review usa un output DTO propio (ReviewOutput) vía ReviewOutputProvider,
 * así que la resolución automática de IRI a objeto falla para él. Se
 * resuelven a mano en ReportProcessor.
 *
 * Las dos reglas (exactamente un target, reasonOtherText condicional) viven
 * aquí como #[Assert\Callback] — mismo patrón que
 * ReviewInput::validateAcademicYear — en vez de un Constraint de clase
 * dedicado: la validación ocurre sobre el DTO de entrada (ValidateProcessor
 * de API Platform), nunca sobre la entidad Report directamente.
 */
final class ReportInput
{
    public ?string $review = null;

    public ?string $professor = null;

    #[Assert\NotNull]
    public ?ReportReason $reason = null;

    public ?string $reasonOtherText = null;

    #[Assert\Callback]
    public function validateExactlyOneTarget(ExecutionContextInterface $context): void
    {
        $targets = array_filter([$this->review, $this->professor], static fn (?string $v) => null !== $v && '' !== $v);

        if (1 !== \count($targets)) {
            $context->buildViolation('Una denuncia debe referirse exactamente a una review o a un professor, nunca a ambos ni a ninguno.')
                ->atPath('review')
                ->addViolation();
        }
    }

    #[Assert\Callback]
    public function validateReasonOtherText(ExecutionContextInterface $context): void
    {
        $hasText = null !== $this->reasonOtherText && '' !== trim($this->reasonOtherText);

        if (ReportReason::Otro === $this->reason && !$hasText) {
            $context->buildViolation('reasonOtherText es obligatorio cuando reason es "otro".')
                ->atPath('reasonOtherText')
                ->addViolation();
        }

        if (ReportReason::Otro !== $this->reason && $hasText) {
            $context->buildViolation('reasonOtherText solo se admite cuando reason es "otro".')
                ->atPath('reasonOtherText')
                ->addViolation();
        }
    }
}
