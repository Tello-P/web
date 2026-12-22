<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use App\ApiResource\ReviewInput;
use App\ApiResource\ReviewLikeStatus;
use App\ApiResource\ReviewModerationInput;
use App\ApiResource\ReviewOutput;
use App\Enum\ReviewStatus;
use App\Repository\ReviewRepository;
use App\State\ReviewDeleteProcessor;
use App\State\ReviewLikeToggleProcessor;
use App\State\ReviewModerationProcessor;
use App\State\ReviewOutputProvider;
use App\State\ReviewProcessor;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: ReviewRepository::class)]
#[ORM\Table(name: 'review')]
#[ORM\UniqueConstraint(name: 'uniq_user_professor_subject', columns: ['user_id', 'professor_subject_id'], options: ['where' => '(deleted_at IS NULL)'])]
#[ApiResource(
    operations: [
        new Get(provider: ReviewOutputProvider::class),
        new GetCollection(provider: ReviewOutputProvider::class),
        new Post(security: "is_granted('ROLE_USER')", processor: ReviewProcessor::class),
        new Put(security: "is_granted('EDIT', object)", processor: ReviewProcessor::class),
        new Delete(security: "is_granted('DELETE', object)", processor: ReviewDeleteProcessor::class, input: false),
        new Post(
            uriTemplate: '/reviews/{id}/like',
            status: 200,
            input: false,
            output: ReviewLikeStatus::class,
            normalizationContext: ['groups' => ['review_like:read']],
            security: "is_granted('ROLE_USER')",
            processor: ReviewLikeToggleProcessor::class,
        ),
        new Post(
            uriTemplate: '/reviews/{id}/moderate',
            status: 200,
            input: ReviewModerationInput::class,
            security: "is_granted('ROLE_ADMIN')",
            processor: ReviewModerationProcessor::class,
        ),
    ],
    input: ReviewInput::class,
    output: ReviewOutput::class,
    normalizationContext: ['groups' => ['review:read']],
)]
class Review
{
    #[ORM\Id, ORM\Column(type: 'uuid', unique: true)]
    #[ORM\GeneratedValue(strategy: 'NONE')]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false)]
    private User $user;

    #[ORM\ManyToOne(targetEntity: ProfessorSubject::class)]
    #[ORM\JoinColumn(name: 'professor_subject_id', nullable: false, onDelete: 'NO ACTION')]
    private ProfessorSubject $professorSubject;

    // ── Puntuación ────────────────────────────────────────────────────────────

    #[ORM\Column]
    #[Assert\Range(min: 1, max: 10)]
    private int $scoreGlobal = 0;

    #[ORM\Column(nullable: true)]
    #[Assert\Range(min: 1, max: 10)]
    private ?int $scoreDifficulty = null;

    #[ORM\Column(nullable: true)]
    #[Assert\Range(min: 1, max: 10)]
    private ?int $scoreWorkload = null;

    #[ORM\Column(nullable: true)]
    #[Assert\Range(min: 1, max: 10)]
    private ?int $scoreExamDifficulty = null;

    // ── General ───────────────────────────────────────────────────────────────

    #[ORM\Column(nullable: true)]
    private ?bool $attendanceMandatory = null;

    #[ORM\Column(nullable: true)]
    private ?bool $attendanceCountsForGrade = null;

    #[ORM\Column(nullable: true)]
    private ?bool $manyAssignments = null;

    #[ORM\Column(nullable: true)]
    private ?bool $assignmentsWeightMoreThanExam = null;

    #[ORM\Column(nullable: true)]
    private ?bool $allowsNotesInExam = null;

    #[ORM\Column(nullable: true)]
    private ?bool $participationBoostsGrade = null;

    #[ORM\Column(nullable: true)]
    private ?bool $explainsWell = null;

    #[ORM\Column(nullable: true)]
    private ?bool $accessible = null;

    #[ORM\Column(nullable: true)]
    private ?bool $examIsTest = null;

    #[ORM\Column(nullable: true)]
    private ?bool $givesSecondChances = null;

    #[ORM\Column(nullable: true)]
    private ?bool $followsFixedSyllabus = null;

    #[ORM\Column(nullable: true)]
    private ?bool $gradesQuickly = null;

    // ── Exámenes ──────────────────────────────────────────────────────────────

    #[ORM\Column(nullable: true)]
    private ?bool $repeatsOldExams = null;

    /** ¿Los fallos restan? */
    #[ORM\Column(nullable: true)]
    private ?bool $wrongAnswerPenalty = null;

    /** Cuánto resta: "1/4", "1/3", "1/2". Solo relevante si $wrongAnswerPenalty = true. */
    #[ORM\Column(length: 10, nullable: true)]
    private ?string $wrongAnswerPenaltyAmount = null;

    #[ORM\Column(nullable: true)]
    private ?bool $reusesOldQuestions = null;

    #[ORM\Column(nullable: true)]
    private ?bool $givesClosedSyllabus = null;

    #[ORM\Column(nullable: true)]
    private ?bool $unexpectedExams = null;

    #[ORM\Column(nullable: true)]
    private ?bool $sharesSampleExams = null;

    #[ORM\Column(nullable: true)]
    private ?bool $allowsCalculatorFormulaSheet = null;

    #[ORM\Column(nullable: true)]
    private ?bool $roundsUpFinalGrade = null;

    // ── Trucos para aprobar ───────────────────────────────────────────────────

    #[ORM\Column(nullable: true)]
    private ?bool $hasPartialExams = null;

    #[ORM\Column(nullable: true)]
    private ?bool $savesPartialGrades = null;

    #[ORM\Column(nullable: true)]
    private ?bool $assignmentsBoostGradeALot = null;

    #[ORM\Column(nullable: true)]
    private ?bool $hasFinalExam = null;

    #[ORM\Column(nullable: true)]
    private ?bool $canPassWithoutAttending = null;

    #[ORM\Column(nullable: true)]
    private ?bool $extraPoints = null;

    #[ORM\Column(nullable: true)]
    private ?bool $averagesEvenIfFail = null;

    /** true = fama de hueso, false = fama de fácil */
    #[ORM\Column(nullable: true)]
    private ?bool $reputationHard = null;

    // ── Logística ─────────────────────────────────────────────────────────────

    #[ORM\Column(nullable: true)]
    private ?bool $takesAttendance = null;

    /** "siempre", "a veces", "raramente". Solo relevante si $takesAttendance = true. */
    #[ORM\Column(length: 50, nullable: true)]
    private ?string $attendanceFrequency = null;

    #[ORM\Column(nullable: true)]
    private ?bool $penalizesSpelling = null;

    #[ORM\Column(nullable: true)]
    private ?bool $allowsLateSubmissions = null;

    #[ORM\Column(nullable: true)]
    private ?bool $requiresTutoringSessions = null;

    #[ORM\Column(nullable: true)]
    private ?bool $hasRecordedClassesOrOnlineMaterial = null;

    // ── Metadatos ─────────────────────────────────────────────────────────────

    #[ORM\Column(length: 20, enumType: ReviewStatus::class)]
    #[ApiProperty(writable: false)]
    private ReviewStatus $status = ReviewStatus::Published;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at')]
    #[ApiProperty(writable: false)]
    private \DateTime $updatedAt;

    #[ORM\Column(name: 'deleted_at', nullable: true)]
    #[ApiProperty(writable: false)]
    private ?\DateTime $deletedAt = null;

    #[ORM\Column(name: 'excluded_from_aggregate')]
    #[ApiProperty(writable: false)]
    private bool $excludedFromAggregate = false;

    /**
     * NO ACTION hacia review_tag: borrar una etiqueta en uso debe dar 409, no
     * quitarla en silencio de las reseñas. Sin API directa: solo se escribe a
     * través de ReviewProcessor.
     *
     * @var Collection<int, ReviewTag>
     */
    #[ORM\ManyToMany(targetEntity: ReviewTag::class)]
    #[ORM\JoinTable(name: 'review_tag_pivot')]
    #[ORM\JoinColumn(name: 'review_id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'review_tag_id', onDelete: 'NO ACTION')]
    #[ApiProperty(writable: false)]
    private Collection $tags;

    public function __construct()
    {
        $this->id = Uuid::v7();
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = new \DateTime();
        $this->tags = new ArrayCollection();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function setUser(User $user): static
    {
        $this->user = $user;

        return $this;
    }

    public function getProfessorSubject(): ProfessorSubject
    {
        return $this->professorSubject;
    }

    public function setProfessorSubject(ProfessorSubject $ps): static
    {
        $this->professorSubject = $ps;

        return $this;
    }

    public function getScoreGlobal(): int
    {
        return $this->scoreGlobal;
    }

    public function setScoreGlobal(int $v): static
    {
        $this->scoreGlobal = $v;

        return $this;
    }

    public function getScoreDifficulty(): ?int
    {
        return $this->scoreDifficulty;
    }

    public function setScoreDifficulty(?int $v): static
    {
        $this->scoreDifficulty = $v;

        return $this;
    }

    public function getScoreWorkload(): ?int
    {
        return $this->scoreWorkload;
    }

    public function setScoreWorkload(?int $v): static
    {
        $this->scoreWorkload = $v;

        return $this;
    }

    public function getScoreExamDifficulty(): ?int
    {
        return $this->scoreExamDifficulty;
    }

    public function setScoreExamDifficulty(?int $v): static
    {
        $this->scoreExamDifficulty = $v;

        return $this;
    }

    public function getAttendanceMandatory(): ?bool
    {
        return $this->attendanceMandatory;
    }

    public function setAttendanceMandatory(?bool $v): static
    {
        $this->attendanceMandatory = $v;

        return $this;
    }

    public function getAttendanceCountsForGrade(): ?bool
    {
        return $this->attendanceCountsForGrade;
    }

    public function setAttendanceCountsForGrade(?bool $v): static
    {
        $this->attendanceCountsForGrade = $v;

        return $this;
    }

    public function getManyAssignments(): ?bool
    {
        return $this->manyAssignments;
    }

    public function setManyAssignments(?bool $v): static
    {
        $this->manyAssignments = $v;

        return $this;
    }

    public function getAssignmentsWeightMoreThanExam(): ?bool
    {
        return $this->assignmentsWeightMoreThanExam;
    }

    public function setAssignmentsWeightMoreThanExam(?bool $v): static
    {
        $this->assignmentsWeightMoreThanExam = $v;

        return $this;
    }

    public function getAllowsNotesInExam(): ?bool
    {
        return $this->allowsNotesInExam;
    }

    public function setAllowsNotesInExam(?bool $v): static
    {
        $this->allowsNotesInExam = $v;

        return $this;
    }

    public function getParticipationBoostsGrade(): ?bool
    {
        return $this->participationBoostsGrade;
    }

    public function setParticipationBoostsGrade(?bool $v): static
    {
        $this->participationBoostsGrade = $v;

        return $this;
    }

    public function getExplainsWell(): ?bool
    {
        return $this->explainsWell;
    }

    public function setExplainsWell(?bool $v): static
    {
        $this->explainsWell = $v;

        return $this;
    }

    public function getAccessible(): ?bool
    {
        return $this->accessible;
    }

    public function setAccessible(?bool $v): static
    {
        $this->accessible = $v;

        return $this;
    }

    public function getExamIsTest(): ?bool
    {
        return $this->examIsTest;
    }

    public function setExamIsTest(?bool $v): static
    {
        $this->examIsTest = $v;

        return $this;
    }

    public function getGivesSecondChances(): ?bool
    {
        return $this->givesSecondChances;
    }

    public function setGivesSecondChances(?bool $v): static
    {
        $this->givesSecondChances = $v;

        return $this;
    }

    public function getFollowsFixedSyllabus(): ?bool
    {
        return $this->followsFixedSyllabus;
    }

    public function setFollowsFixedSyllabus(?bool $v): static
    {
        $this->followsFixedSyllabus = $v;

        return $this;
    }

    public function getGradesQuickly(): ?bool
    {
        return $this->gradesQuickly;
    }

    public function setGradesQuickly(?bool $v): static
    {
        $this->gradesQuickly = $v;

        return $this;
    }

    public function getRepeatsOldExams(): ?bool
    {
        return $this->repeatsOldExams;
    }

    public function setRepeatsOldExams(?bool $v): static
    {
        $this->repeatsOldExams = $v;

        return $this;
    }

    public function getWrongAnswerPenalty(): ?bool
    {
        return $this->wrongAnswerPenalty;
    }

    public function setWrongAnswerPenalty(?bool $v): static
    {
        $this->wrongAnswerPenalty = $v;

        return $this;
    }

    public function getWrongAnswerPenaltyAmount(): ?string
    {
        return $this->wrongAnswerPenaltyAmount;
    }

    public function setWrongAnswerPenaltyAmount(?string $v): static
    {
        $this->wrongAnswerPenaltyAmount = $v;

        return $this;
    }

    public function getReusesOldQuestions(): ?bool
    {
        return $this->reusesOldQuestions;
    }

    public function setReusesOldQuestions(?bool $v): static
    {
        $this->reusesOldQuestions = $v;

        return $this;
    }

    public function getGivesClosedSyllabus(): ?bool
    {
        return $this->givesClosedSyllabus;
    }

    public function setGivesClosedSyllabus(?bool $v): static
    {
        $this->givesClosedSyllabus = $v;

        return $this;
    }

    public function getUnexpectedExams(): ?bool
    {
        return $this->unexpectedExams;
    }

    public function setUnexpectedExams(?bool $v): static
    {
        $this->unexpectedExams = $v;

        return $this;
    }

    public function getSharesSampleExams(): ?bool
    {
        return $this->sharesSampleExams;
    }

    public function setSharesSampleExams(?bool $v): static
    {
        $this->sharesSampleExams = $v;

        return $this;
    }

    public function getAllowsCalculatorFormulaSheet(): ?bool
    {
        return $this->allowsCalculatorFormulaSheet;
    }

    public function setAllowsCalculatorFormulaSheet(?bool $v): static
    {
        $this->allowsCalculatorFormulaSheet = $v;

        return $this;
    }

    public function getRoundsUpFinalGrade(): ?bool
    {
        return $this->roundsUpFinalGrade;
    }

    public function setRoundsUpFinalGrade(?bool $v): static
    {
        $this->roundsUpFinalGrade = $v;

        return $this;
    }

    public function getHasPartialExams(): ?bool
    {
        return $this->hasPartialExams;
    }

    public function setHasPartialExams(?bool $v): static
    {
        $this->hasPartialExams = $v;

        return $this;
    }

    public function getSavesPartialGrades(): ?bool
    {
        return $this->savesPartialGrades;
    }

    public function setSavesPartialGrades(?bool $v): static
    {
        $this->savesPartialGrades = $v;

        return $this;
    }

    public function getAssignmentsBoostGradeALot(): ?bool
    {
        return $this->assignmentsBoostGradeALot;
    }

    public function setAssignmentsBoostGradeALot(?bool $v): static
    {
        $this->assignmentsBoostGradeALot = $v;

        return $this;
    }

    public function getHasFinalExam(): ?bool
    {
        return $this->hasFinalExam;
    }

    public function setHasFinalExam(?bool $v): static
    {
        $this->hasFinalExam = $v;

        return $this;
    }

    public function getCanPassWithoutAttending(): ?bool
    {
        return $this->canPassWithoutAttending;
    }

    public function setCanPassWithoutAttending(?bool $v): static
    {
        $this->canPassWithoutAttending = $v;

        return $this;
    }

    public function getExtraPoints(): ?bool
    {
        return $this->extraPoints;
    }

    public function setExtraPoints(?bool $v): static
    {
        $this->extraPoints = $v;

        return $this;
    }

    public function getAveragesEvenIfFail(): ?bool
    {
        return $this->averagesEvenIfFail;
    }

    public function setAveragesEvenIfFail(?bool $v): static
    {
        $this->averagesEvenIfFail = $v;

        return $this;
    }

    public function getReputationHard(): ?bool
    {
        return $this->reputationHard;
    }

    public function setReputationHard(?bool $v): static
    {
        $this->reputationHard = $v;

        return $this;
    }

    public function getTakesAttendance(): ?bool
    {
        return $this->takesAttendance;
    }

    public function setTakesAttendance(?bool $v): static
    {
        $this->takesAttendance = $v;

        return $this;
    }

    public function getAttendanceFrequency(): ?string
    {
        return $this->attendanceFrequency;
    }

    public function setAttendanceFrequency(?string $v): static
    {
        $this->attendanceFrequency = $v;

        return $this;
    }

    public function getPenalizesSpelling(): ?bool
    {
        return $this->penalizesSpelling;
    }

    public function setPenalizesSpelling(?bool $v): static
    {
        $this->penalizesSpelling = $v;

        return $this;
    }

    public function getAllowsLateSubmissions(): ?bool
    {
        return $this->allowsLateSubmissions;
    }

    public function setAllowsLateSubmissions(?bool $v): static
    {
        $this->allowsLateSubmissions = $v;

        return $this;
    }

    public function getRequiresTutoringSessions(): ?bool
    {
        return $this->requiresTutoringSessions;
    }

    public function setRequiresTutoringSessions(?bool $v): static
    {
        $this->requiresTutoringSessions = $v;

        return $this;
    }

    public function getHasRecordedClassesOrOnlineMaterial(): ?bool
    {
        return $this->hasRecordedClassesOrOnlineMaterial;
    }

    public function setHasRecordedClassesOrOnlineMaterial(?bool $v): static
    {
        $this->hasRecordedClassesOrOnlineMaterial = $v;

        return $this;
    }

    public function getStatus(): ReviewStatus
    {
        return $this->status;
    }

    public function setStatus(ReviewStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTime
    {
        return $this->updatedAt;
    }

    public function setUpdatedAt(\DateTime $updatedAt): static
    {
        $this->updatedAt = $updatedAt;

        return $this;
    }

    public function getDeletedAt(): ?\DateTime
    {
        return $this->deletedAt;
    }

    public function setDeletedAt(?\DateTime $deletedAt): static
    {
        $this->deletedAt = $deletedAt;

        return $this;
    }

    public function isExcludedFromAggregate(): bool
    {
        return $this->excludedFromAggregate;
    }

    public function setExcludedFromAggregate(bool $v): static
    {
        $this->excludedFromAggregate = $v;

        return $this;
    }

    /**
     * @return Collection<int, ReviewTag>
     */
    public function getTags(): Collection
    {
        return $this->tags;
    }

    /**
     * Sustituye el conjunto entero. Modifica la colección en vez de asignar
     * otra para que Doctrine solo escriba la diferencia.
     *
     * @param list<ReviewTag> $tags
     */
    public function setTags(array $tags): static
    {
        foreach ($this->tags as $tag) {
            if (!\in_array($tag, $tags, true)) {
                $this->tags->removeElement($tag);
            }
        }

        foreach ($tags as $tag) {
            if (!$this->tags->contains($tag)) {
                $this->tags->add($tag);
            }
        }

        return $this;
    }
}
