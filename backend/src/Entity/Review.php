<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use App\ApiResource\PublicReviewOutput;
use App\ApiResource\ReviewInput;
use App\ApiResource\ReviewLikeStatus;
use App\ApiResource\ReviewModerationInput;
use App\ApiResource\ReviewOutput;
use App\Enum\Attendance;
use App\Enum\ReviewStatus;
use App\Repository\ReviewRepository;
use App\State\AdminReviewsProvider;
use App\State\MyReviewsProvider;
use App\State\PublicReviewProvider;
use App\State\ReviewDeleteProcessor;
use App\State\ReviewLikeToggleProcessor;
use App\State\ReviewModerationProcessor;
use App\State\ReviewProcessor;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: ReviewRepository::class)]
#[ORM\Table(name: 'review')]
#[ORM\UniqueConstraint(name: 'uniq_user_professor_subject', columns: ['user_id', 'professor_subject_id'], options: ['where' => '(deleted_at IS NULL)'])]
#[ApiResource(
    operations: [
        // Lectura pública: siempre por publicId y con PublicReviewOutput, que no
        // tiene autor, alias ni fecha. Get va primera porque de ella sale la IRI
        // de Review en cualquier otra respuesta (por ejemplo, la de Report).
        new Get(
            uriTemplate: '/reviews/{publicId}',
            uriVariables: ['publicId' => new Link(fromClass: self::class, identifiers: ['publicId'])],
            output: PublicReviewOutput::class,
            normalizationContext: ['groups' => ['review:public']],
            provider: PublicReviewProvider::class,
        ),
        new GetCollection(
            paginationClientItemsPerPage: true,
            paginationMaximumItemsPerPage: 100,
            output: PublicReviewOutput::class,
            normalizationContext: ['groups' => ['review:public']],
            provider: PublicReviewProvider::class,
        ),
        new Post(
            uriTemplate: '/reviews/{publicId}/like',
            uriVariables: ['publicId' => new Link(fromClass: self::class, identifiers: ['publicId'])],
            status: 200,
            input: false,
            output: ReviewLikeStatus::class,
            normalizationContext: ['groups' => ['review_like:read']],
            security: "is_granted('ROLE_USER')",
            processor: ReviewLikeToggleProcessor::class,
        ),
        // Autor y administración: por id interno y con ReviewOutput.
        new GetCollection(
            uriTemplate: '/me/reviews',
            security: "is_granted('ROLE_USER')",
            paginationEnabled: false,
            provider: MyReviewsProvider::class,
        ),
        new GetCollection(
            uriTemplate: '/admin/reviews',
            security: "is_granted('ROLE_ADMIN')",
            paginationEnabled: false,
            normalizationContext: ['groups' => ['review:read', 'review:admin'], 'skip_null_values' => false],
            provider: AdminReviewsProvider::class,
        ),
        new Post(security: "is_granted('ROLE_USER')", processor: ReviewProcessor::class),
        new Put(security: "is_granted('EDIT', object)", processor: ReviewProcessor::class),
        new Delete(security: "is_granted('DELETE', object)", processor: ReviewDeleteProcessor::class, input: false),
        new Post(
            uriTemplate: '/reviews/{id}/moderate',
            status: 200,
            input: ReviewModerationInput::class,
            normalizationContext: ['groups' => ['review:read', 'review:admin'], 'skip_null_values' => false],
            security: "is_granted('ROLE_ADMIN')",
            processor: ReviewModerationProcessor::class,
        ),
    ],
    input: ReviewInput::class,
    output: ReviewOutput::class,
    normalizationContext: ['groups' => ['review:read'], 'skip_null_values' => false],
)]
class Review
{
    #[ORM\Id, ORM\Column(type: 'uuid', unique: true)]
    #[ORM\GeneratedValue(strategy: 'NONE')]
    private Uuid $id;

    /**
     * Identificador para el público: UUID v4, sin relación con $id. El id
     * interno es v7 y lleva dentro la hora exacta de creación, así que solo lo
     * ven el autor y los administradores.
     */
    #[ORM\Column(name: 'public_id', type: 'uuid', unique: true)]
    #[ApiProperty(writable: false)]
    private Uuid $publicId;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false)]
    private User $user;

    #[ORM\ManyToOne(targetEntity: ProfessorSubject::class)]
    #[ORM\JoinColumn(name: 'professor_subject_id', nullable: false, onDelete: 'NO ACTION')]
    private ProfessorSubject $professorSubject;

    // ── Puntuación (obligatoria) ──────────────────────────────────────────────

    #[ORM\Column]
    private int $scoreGlobal = 0;

    #[ORM\Column]
    private int $scoreDifficulty = 0;

    #[ORM\Column]
    private int $scoreWorkload = 0;

    /** Año de inicio del curso: 2025 = 2025-26. */
    #[ORM\Column(name: 'academic_year')]
    private int $academicYear = 0;

    // ── Preguntas (null = sin contestar, nunca "no") ──────────────────────────

    #[ORM\Column(length: 20, nullable: true, enumType: Attendance::class)]
    private ?Attendance $attendance = null;

    /** ¿El examen es tipo test? */
    #[ORM\Column(nullable: true)]
    private ?bool $examIsTest = null;

    /** ¿Los fallos restan? Solo tiene sentido si $examIsTest = true. */
    #[ORM\Column(nullable: true)]
    private ?bool $wrongAnswerPenalty = null;

    #[ORM\Column(nullable: true)]
    private ?bool $hasPartialExams = null;

    #[ORM\Column(nullable: true)]
    private ?bool $allowsMaterialInExam = null;

    #[ORM\Column(nullable: true)]
    private ?bool $sharesSampleExams = null;

    #[ORM\Column(nullable: true)]
    private ?bool $examMatchesClass = null;

    #[ORM\Column(nullable: true)]
    private ?bool $explainsWell = null;

    #[ORM\Column(nullable: true)]
    private ?bool $accessible = null;

    #[ORM\Column(nullable: true)]
    private ?bool $gradesQuickly = null;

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
        $this->publicId = Uuid::v4();
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = new \DateTime();
        $this->tags = new ArrayCollection();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getPublicId(): Uuid
    {
        return $this->publicId;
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

    public function setScoreGlobal(int $scoreGlobal): static
    {
        $this->scoreGlobal = $scoreGlobal;

        return $this;
    }

    public function getScoreDifficulty(): int
    {
        return $this->scoreDifficulty;
    }

    public function setScoreDifficulty(int $scoreDifficulty): static
    {
        $this->scoreDifficulty = $scoreDifficulty;

        return $this;
    }

    public function getScoreWorkload(): int
    {
        return $this->scoreWorkload;
    }

    public function setScoreWorkload(int $scoreWorkload): static
    {
        $this->scoreWorkload = $scoreWorkload;

        return $this;
    }

    public function getAcademicYear(): int
    {
        return $this->academicYear;
    }

    public function setAcademicYear(int $academicYear): static
    {
        $this->academicYear = $academicYear;

        return $this;
    }

    public function getAttendance(): ?Attendance
    {
        return $this->attendance;
    }

    public function setAttendance(?Attendance $attendance): static
    {
        $this->attendance = $attendance;

        return $this;
    }

    public function getExamIsTest(): ?bool
    {
        return $this->examIsTest;
    }

    public function setExamIsTest(?bool $examIsTest): static
    {
        $this->examIsTest = $examIsTest;

        return $this;
    }

    public function getWrongAnswerPenalty(): ?bool
    {
        return $this->wrongAnswerPenalty;
    }

    public function setWrongAnswerPenalty(?bool $wrongAnswerPenalty): static
    {
        $this->wrongAnswerPenalty = $wrongAnswerPenalty;

        return $this;
    }

    public function getHasPartialExams(): ?bool
    {
        return $this->hasPartialExams;
    }

    public function setHasPartialExams(?bool $hasPartialExams): static
    {
        $this->hasPartialExams = $hasPartialExams;

        return $this;
    }

    public function getAllowsMaterialInExam(): ?bool
    {
        return $this->allowsMaterialInExam;
    }

    public function setAllowsMaterialInExam(?bool $allowsMaterialInExam): static
    {
        $this->allowsMaterialInExam = $allowsMaterialInExam;

        return $this;
    }

    public function getSharesSampleExams(): ?bool
    {
        return $this->sharesSampleExams;
    }

    public function setSharesSampleExams(?bool $sharesSampleExams): static
    {
        $this->sharesSampleExams = $sharesSampleExams;

        return $this;
    }

    public function getExamMatchesClass(): ?bool
    {
        return $this->examMatchesClass;
    }

    public function setExamMatchesClass(?bool $examMatchesClass): static
    {
        $this->examMatchesClass = $examMatchesClass;

        return $this;
    }

    public function getExplainsWell(): ?bool
    {
        return $this->explainsWell;
    }

    public function setExplainsWell(?bool $explainsWell): static
    {
        $this->explainsWell = $explainsWell;

        return $this;
    }

    public function getAccessible(): ?bool
    {
        return $this->accessible;
    }

    public function setAccessible(?bool $accessible): static
    {
        $this->accessible = $accessible;

        return $this;
    }

    public function getGradesQuickly(): ?bool
    {
        return $this->gradesQuickly;
    }

    public function setGradesQuickly(?bool $gradesQuickly): static
    {
        $this->gradesQuickly = $gradesQuickly;

        return $this;
    }

    public function getHasRecordedClassesOrOnlineMaterial(): ?bool
    {
        return $this->hasRecordedClassesOrOnlineMaterial;
    }

    public function setHasRecordedClassesOrOnlineMaterial(?bool $hasRecordedClassesOrOnlineMaterial): static
    {
        $this->hasRecordedClassesOrOnlineMaterial = $hasRecordedClassesOrOnlineMaterial;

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
