<?php

namespace App\ApiResource;

use App\Enum\ReportReason;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

final class ReportInput
{
    /** Por publicId, el único id de reseña que conoce el público. */
    public ?string $review = null;
    public ?string $professor = null;
    public ?string $subject = null;
    public ?string $degree = null;
    public ?string $targetUser = null;

    #[Assert\NotNull]
    public ?ReportReason $reason = null;

    public ?string $reasonOtherText = null;

    #[Assert\Callback]
    public function validateExactlyOneTarget(ExecutionContextInterface $context): void
    {
        $targets = array_filter(
            [$this->review, $this->professor, $this->subject, $this->degree, $this->targetUser],
            static fn (?string $v) => null !== $v && '' !== $v,
        );

        if (1 !== \count($targets)) {
            $context->buildViolation('Una denuncia debe referirse exactamente a un elemento (review, profesor, asignatura, grado o usuario).')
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
