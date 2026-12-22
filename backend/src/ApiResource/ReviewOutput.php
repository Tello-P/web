<?php

namespace App\ApiResource;

use Symfony\Component\Serializer\Attribute\Groups;

final class ReviewOutput
{
    #[Groups(['review:read'])]
    public string $id = '';

    #[Groups(['review:read'])]
    public string $username = '';

    /** Fecha a día, formato Y-m-d — nunca hora exacta. */
    #[Groups(['review:read'])]
    public string $date = '';

    #[Groups(['review:read'])]
    public string $subjectName = '';

    #[Groups(['review:read'])]
    public string $subjectIri = '';

    #[Groups(['review:read'])]
    public string $degreeIri = '';

    #[Groups(['review:read'])]
    public string $degreeName = '';

    #[Groups(['review:read'])]
    public string $userId = '';

    #[Groups(['review:read'])]
    public int $likeCount = 0;

    #[Groups(['review:read'])]
    public bool $likedByMe = false;

    // ── Puntuación ────────────────────────────────────────────────────────────

    #[Groups(['review:read'])]
    public int $scoreGlobal = 0;

    #[Groups(['review:read'])]
    public ?int $scoreDifficulty = null;

    #[Groups(['review:read'])]
    public ?int $scoreWorkload = null;

    #[Groups(['review:read'])]
    public ?int $scoreExamDifficulty = null;

    // ── General ───────────────────────────────────────────────────────────────

    #[Groups(['review:read'])]
    public ?bool $attendanceMandatory = null;

    #[Groups(['review:read'])]
    public ?bool $attendanceCountsForGrade = null;

    #[Groups(['review:read'])]
    public ?bool $manyAssignments = null;

    #[Groups(['review:read'])]
    public ?bool $assignmentsWeightMoreThanExam = null;

    #[Groups(['review:read'])]
    public ?bool $allowsNotesInExam = null;

    #[Groups(['review:read'])]
    public ?bool $participationBoostsGrade = null;

    #[Groups(['review:read'])]
    public ?bool $explainsWell = null;

    #[Groups(['review:read'])]
    public ?bool $accessible = null;

    #[Groups(['review:read'])]
    public ?bool $examIsTest = null;

    #[Groups(['review:read'])]
    public ?bool $givesSecondChances = null;

    #[Groups(['review:read'])]
    public ?bool $followsFixedSyllabus = null;

    #[Groups(['review:read'])]
    public ?bool $gradesQuickly = null;

    // ── Exámenes ──────────────────────────────────────────────────────────────

    #[Groups(['review:read'])]
    public ?bool $repeatsOldExams = null;

    #[Groups(['review:read'])]
    public ?bool $wrongAnswerPenalty = null;

    #[Groups(['review:read'])]
    public ?string $wrongAnswerPenaltyAmount = null;

    #[Groups(['review:read'])]
    public ?bool $reusesOldQuestions = null;

    #[Groups(['review:read'])]
    public ?bool $givesClosedSyllabus = null;

    #[Groups(['review:read'])]
    public ?bool $unexpectedExams = null;

    #[Groups(['review:read'])]
    public ?bool $sharesSampleExams = null;

    #[Groups(['review:read'])]
    public ?bool $allowsCalculatorFormulaSheet = null;

    #[Groups(['review:read'])]
    public ?bool $roundsUpFinalGrade = null;

    // ── Trucos para aprobar ───────────────────────────────────────────────────

    #[Groups(['review:read'])]
    public ?bool $hasPartialExams = null;

    #[Groups(['review:read'])]
    public ?bool $savesPartialGrades = null;

    #[Groups(['review:read'])]
    public ?bool $assignmentsBoostGradeALot = null;

    #[Groups(['review:read'])]
    public ?bool $hasFinalExam = null;

    #[Groups(['review:read'])]
    public ?bool $canPassWithoutAttending = null;

    #[Groups(['review:read'])]
    public ?bool $extraPoints = null;

    #[Groups(['review:read'])]
    public ?bool $averagesEvenIfFail = null;

    #[Groups(['review:read'])]
    public ?bool $reputationHard = null;

    // ── Logística ─────────────────────────────────────────────────────────────

    #[Groups(['review:read'])]
    public ?bool $takesAttendance = null;

    #[Groups(['review:read'])]
    public ?string $attendanceFrequency = null;

    #[Groups(['review:read'])]
    public ?bool $penalizesSpelling = null;

    #[Groups(['review:read'])]
    public ?bool $allowsLateSubmissions = null;

    #[Groups(['review:read'])]
    public ?bool $requiresTutoringSessions = null;

    #[Groups(['review:read'])]
    public ?bool $hasRecordedClassesOrOnlineMaterial = null;

    // ── Etiquetas ─────────────────────────────────────────────────────────────

    /**
     * Incluye las retiradas que la reseña ya llevaba.
     *
     * @var list<array{id: string, name: string}>
     */
    #[Groups(['review:read'])]
    public array $tags = [];
}
