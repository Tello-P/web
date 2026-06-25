<?php

namespace App\ApiResource;

use App\Entity\ProfessorSubject;
use Symfony\Component\Validator\Constraints as Assert;

final class ReviewInput
{
    #[Assert\NotNull]
    public ?ProfessorSubject $professorSubject = null;

    #[Assert\NotBlank]
    #[Assert\Range(min: 1, max: 10)]
    public int $scoreGlobal = 0;

    #[Assert\NotNull]
    #[Assert\Range(min: 1, max: 10)]
    public ?int $scoreDifficulty = null;

    #[Assert\NotNull]
    #[Assert\Range(min: 1, max: 10)]
    public ?int $scoreWorkload = null;

    #[Assert\NotNull]
    #[Assert\Range(min: 1, max: 10)]
    public ?int $scoreExamDifficulty = null;

    // ── General ───────────────────────────────────────────────────────────────
    public ?bool $attendanceMandatory = null;
    public ?bool $attendanceCountsForGrade = null;
    public ?bool $manyAssignments = null;
    public ?bool $assignmentsWeightMoreThanExam = null;
    public ?bool $allowsNotesInExam = null;
    public ?bool $participationBoostsGrade = null;
    public ?bool $explainsWell = null;
    public ?bool $accessible = null;
    public ?bool $examIsTest = null;
    public ?bool $givesSecondChances = null;
    public ?bool $followsFixedSyllabus = null;
    public ?bool $gradesQuickly = null;

    // ── Exámenes ──────────────────────────────────────────────────────────────
    public ?bool $repeatsOldExams = null;
    public ?bool $wrongAnswerPenalty = null;

    #[Assert\Choice(choices: ['1/4', '1/3', '1/2'], message: 'Valor no válido para la penalización.')]
    public ?string $wrongAnswerPenaltyAmount = null;

    public ?bool $reusesOldQuestions = null;
    public ?bool $givesClosedSyllabus = null;
    public ?bool $unexpectedExams = null;
    public ?bool $sharesSampleExams = null;
    public ?bool $allowsCalculatorFormulaSheet = null;
    public ?bool $roundsUpFinalGrade = null;

    // ── Trucos para aprobar ───────────────────────────────────────────────────
    public ?bool $hasPartialExams = null;
    public ?bool $savesPartialGrades = null;
    public ?bool $assignmentsBoostGradeALot = null;
    public ?bool $hasFinalExam = null;
    public ?bool $canPassWithoutAttending = null;
    public ?bool $extraPoints = null;
    public ?bool $averagesEvenIfFail = null;
    public ?bool $reputationHard = null;

    // ── Logística ─────────────────────────────────────────────────────────────
    public ?bool $takesAttendance = null;

    #[Assert\Choice(choices: ['siempre', 'a veces', 'raramente'], message: 'Valor no válido para la frecuencia de lista.')]
    public ?string $attendanceFrequency = null;

    public ?bool $penalizesSpelling = null;
    public ?bool $allowsLateSubmissions = null;
    public ?bool $requiresTutoringSessions = null;
    public ?bool $hasRecordedClassesOrOnlineMaterial = null;
}
