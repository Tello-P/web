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

// PARCIAL en I1.4, COMPLETADA en Sprint 3 (I3.1/I3.2): añade la relación con
// ProfessorSubject (no FKs sueltas a Professor/Subject, ver comentario en
// ProfessorSubject.php), el constraint único anti-spam [user, professorSubject],
// academic_year, status y soft-delete (deleted_at + SoftDeleteFilter).
//
// status/updatedAt/deletedAt son ApiProperty(writable: false) Y ausentes de
// ReviewInput a propósito: updatedAt escribible sería una vía directa para
// saltarse el cooldown de 30 días (ver ReviewProcessor); status escribible
// permitiría nacer en Hidden, saltándose la moderación de Sprint 4 (mismo
// vector que Professor::$status en Sprint 2).
#[ORM\Entity(repositoryClass: ReviewRepository::class)]
#[ORM\Table(name: 'review')]
#[ORM\UniqueConstraint(name: 'uniq_user_professor_subject', columns: ['user_id', 'professor_subject_id'])]
#[ApiResource(
    operations: [
        new Get(provider: ReviewOutputProvider::class),
        new GetCollection(provider: ReviewOutputProvider::class),
        new Post(security: "is_granted('ROLE_USER')", processor: ReviewProcessor::class),
        new Put(security: "is_granted('EDIT', object)", processor: ReviewProcessor::class),
        new Delete(security: "is_granted('DELETE', object)", processor: ReviewDeleteProcessor::class, input: false),
        // Toggle de like (Sprint 3, I3.4): no es CRUD de ReviewLike, que no
        // tiene ningún ApiResource propio (sin GetCollection/Get, ver
        // ReviewLike.php) — esta es la única vía de interactuar con los
        // likes. input: false porque no necesita body.
        new Post(
            uriTemplate: '/reviews/{id}/like',
            status: 200,
            input: false,
            output: ReviewLikeStatus::class,
            // Sin esto, el normalizationContext de Review (groups:
            // review:read) se hereda y serializa un body vacío: 'liked'
            // lleva el grupo review_like:read, no review:read.
            normalizationContext: ['groups' => ['review_like:read']],
            security: "is_granted('ROLE_USER')",
            processor: ReviewLikeToggleProcessor::class,
        ),
        // Moderación (Sprint 4, I4.2): hide/restore restringido a
        // ROLE_ADMIN. No es CRUD de Review vía PUT a propósito — status
        // sigue siendo ApiProperty(writable: false) y ausente de
        // ReviewInput, este es el único punto de entrada para moverlo.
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
    // NO ACTION en vez de RESTRICT: ver comentario en Degree::$university.
    #[ORM\JoinColumn(name: 'professor_subject_id', nullable: false, onDelete: 'NO ACTION')]
    private ProfessorSubject $professorSubject;

    #[ORM\Column]
    #[Assert\Range(min: 1, max: 10)]
    private int $scoreGlobal = 0;

    #[ORM\Column]
    #[Assert\Range(min: 1, max: 10)]
    private int $scoreEase = 0;

    #[ORM\Column]
    #[Assert\Range(min: 1, max: 10)]
    private int $scoreLearning = 0;

    #[ORM\Column(type: 'text')]
    private string $description = '';

    #[ORM\Column(type: 'text')]
    private string $tips = '';

    #[ORM\Column(name: 'academic_year')]
    private int $academicYear;

    #[ORM\Column(length: 20, enumType: ReviewStatus::class)]
    #[ApiProperty(writable: false)]
    private ReviewStatus $status = ReviewStatus::Published;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    // Mutable a propósito: es la marca que mide el cooldown de 30 días
    // (ReviewProcessor) y la que se actualiza en cada edición/upsert.
    #[ORM\Column(name: 'updated_at')]
    #[ApiProperty(writable: false)]
    private \DateTime $updatedAt;

    #[ORM\Column(name: 'deleted_at', nullable: true)]
    #[ApiProperty(writable: false)]
    private ?\DateTime $deletedAt = null;

    /**
     * Marca que una Review fue excluida del agregado de Professor por el
     * baneo de su autor (Sprint 5, I5.1) — NO por moderación ni soft-delete,
     * que ya tienen su propio mecanismo (status/deletedAt). Deliberadamente
     * un campo distinto: status/deletedAt no se tocan al banear (la Review
     * sigue siendo "Published, no borrada" desde el punto de vista de
     * moderación/RGPD), solo deja de contar en el agregado público mientras
     * su autor está baneado. Permite a UserBanProcessor saber exactamente
     * qué reseñas reincorporar al desbanear, sin tener que re-derivar nada.
     */
    #[ORM\Column(name: 'excluded_from_aggregate')]
    #[ApiProperty(writable: false)]
    private bool $excludedFromAggregate = false;

    /**
     * Catálogo cerrado (Sprint 5, I5.3): la tabla de unión usa NO ACTION en
     * la FK hacia review_tag (no RESTRICT, ver comentario en ReviewTag) para
     * que borrar un tag en uso dé un 409 traducible, no un 500. No es
     * ApiProperty(writable: false): a diferencia de status/updatedAt, esto
     * SÍ lo elige el autor — pero nunca a través del PersistProcessor por
     * defecto, siempre vía ReviewProcessor (ver su validación de tags antes
     * de tocar agregados).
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

    public function setProfessorSubject(ProfessorSubject $professorSubject): static
    {
        $this->professorSubject = $professorSubject;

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

    public function getScoreEase(): int
    {
        return $this->scoreEase;
    }

    public function setScoreEase(int $scoreEase): static
    {
        $this->scoreEase = $scoreEase;

        return $this;
    }

    public function getScoreLearning(): int
    {
        return $this->scoreLearning;
    }

    public function setScoreLearning(int $scoreLearning): static
    {
        $this->scoreLearning = $scoreLearning;

        return $this;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function setDescription(string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getTips(): string
    {
        return $this->tips;
    }

    public function setTips(string $tips): static
    {
        $this->tips = $tips;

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

    public function setExcludedFromAggregate(bool $excludedFromAggregate): static
    {
        $this->excludedFromAggregate = $excludedFromAggregate;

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
     * Reemplaza la lista completa (no add/remove incremental): ReviewProcessor
     * ya resolvió y validó la lista entera de IDs antes de llamar a esto, no
     * hay un caso de uso parcial.
     *
     * @param list<ReviewTag> $tags
     */
    public function setTags(array $tags): static
    {
        $this->tags = new ArrayCollection($tags);

        return $this;
    }
}
