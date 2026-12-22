<?php

namespace App\ApiResource;

use App\Entity\ProfessorSubject;
use App\Entity\ReviewTag;
use App\Service\AcademicYear;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

final class ReviewInput
{
    public const int MAX_TAGS = 5;

    #[Assert\NotNull]
    public ?ProfessorSubject $professorSubject = null;

    #[Assert\NotNull]
    #[Assert\Range(min: 1, max: 10)]
    public ?int $scoreGlobal = null;

    #[Assert\NotNull]
    #[Assert\Range(min: 1, max: 10)]
    public ?int $scoreDifficulty = null;

    #[Assert\NotNull]
    #[Assert\Range(min: 1, max: 10)]
    public ?int $scoreWorkload = null;

    /** Año de inicio del curso: 2025 = 2025-26. */
    #[Assert\NotNull]
    public ?int $academicYear = null;

    /**
     * "He cursado esta asignatura con este docente". No se guarda: sin él no se
     * acepta la reseña, así que toda reseña guardada lo lleva implícito.
     */
    #[Assert\NotNull(message: 'Confirma que has cursado esta asignatura con este docente.')]
    #[Assert\IsTrue(message: 'Confirma que has cursado esta asignatura con este docente.')]
    public ?bool $attested = null;

    // ── Preguntas opcionales (null = sin contestar) ───────────────────────────

    #[Assert\Choice(choices: ['essential', 'counts', 'optional'], message: 'Valor no válido para la asistencia.')]
    public ?string $attendance = null;

    public ?bool $examIsTest = null;
    public ?bool $wrongAnswerPenalty = null;
    public ?bool $hasPartialExams = null;
    public ?bool $allowsMaterialInExam = null;
    public ?bool $sharesSampleExams = null;
    public ?bool $examMatchesClass = null;
    public ?bool $explainsWell = null;
    public ?bool $accessible = null;
    public ?bool $gradesQuickly = null;
    public ?bool $hasRecordedClassesOrOnlineMaterial = null;

    // ── Etiquetas ─────────────────────────────────────────────────────────────

    /**
     * IRI de ReviewTag, nunca texto libre. Son cadenas y no entidades para que
     * el tope se valide antes de consultar nada y para responder 422, no 400,
     * a una etiqueta inexistente (ver ReviewProcessor::resolveTags).
     *
     * @var list<string>
     */
    #[Assert\Sequentially([
        new Assert\Count(max: self::MAX_TAGS, maxMessage: 'Puedes elegir como máximo {{ limit }} etiquetas.'),
        new Assert\All([
            // Regex da por buenos null y cadena vacía.
            new Assert\NotBlank(message: 'Etiqueta no válida: elige una del catálogo.'),
            new Assert\Regex(pattern: ReviewTag::IRI_PATTERN, message: 'Etiqueta no válida: elige una del catálogo.'),
        ]),
        new Assert\Unique(message: 'No repitas etiquetas.'),
    ])]
    public array $tags = [];

    #[Assert\Callback]
    public function validateAcademicYear(ExecutionContextInterface $context): void
    {
        if (null !== $this->academicYear && !AcademicYear::isReviewable($this->academicYear)) {
            $context->buildViolation('Elige el curso actual o uno de los {{ limit }} anteriores.')
                ->setParameter('{{ limit }}', (string) AcademicYear::MAX_AGE)
                ->atPath('academicYear')
                ->addViolation();
        }
    }

    #[Assert\Callback]
    public function validateWrongAnswerPenalty(ExecutionContextInterface $context): void
    {
        if (null !== $this->wrongAnswerPenalty && true !== $this->examIsTest) {
            $context->buildViolation('Solo se puede indicar si los fallos restan cuando el examen es tipo test.')
                ->atPath('wrongAnswerPenalty')
                ->addViolation();
        }
    }
}
