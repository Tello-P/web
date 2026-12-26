<?php

namespace App\Entity;

use ApiPlatform\Doctrine\Orm\Filter\SearchFilter;
use ApiPlatform\Metadata\ApiFilter;
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use App\ApiResource\CatalogModerationInput;
use App\ApiResource\ProfessorReplyInput;
use App\ApiResource\ProfessorReplyOutput;
use App\Enum\CatalogStatus;
use App\Enum\ProfessorStatus;
use App\Repository\ProfessorSubjectRepository;
use App\State\CatalogModerationProcessor;
use App\State\ProfessorReplyDeleteProcessor;
use App\State\ProfessorReplyProcessor;
use App\State\ProfessorReplyProvider;
use App\State\ProfessorSubjectProcessor;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

// Creada en Sprint 2 (I2.3). Pivote real profesor-asignatura: la futura
// Review (Sprint 3, I3.1) referenciará esta entidad, no FKs sueltas a
// Professor/Subject por separado. El constraint único [professor, subject]
// es la barrera dura contra duplicados; ProfessorSubjectProcessor lo traduce a
// un 409 que no dice si la asociación existe, está pendiente o fue retirada.
//
// ApiFilter (Sprint 6, I6.1): GET /professor_subjects?professor=<id>, para
// que la ficha de profesor del frontend resuelva qué asignaturas puede
// reseñar sin traer la colección completa. Entidad estándar sin provider
// propio, así que el SearchFilter de Doctrine ya cubre esto sin código
// adicional.
#[ORM\Entity(repositoryClass: ProfessorSubjectRepository::class)]
#[ORM\Table(name: 'professor_subject')]
#[ORM\UniqueConstraint(name: 'uniq_professor_subject', columns: ['professor_id', 'subject_id'])]
#[ApiFilter(SearchFilter::class, properties: ['professor' => 'exact', 'subject' => 'exact'])]
#[ApiResource(
    operations: [
        new GetCollection(order: ['id' => 'ASC']),
        new Get(),
        new Get(
            uriTemplate: '/admin/professor_subjects/{id}/reply',
            security: "is_granted('ROLE_ADMIN')",
            output: ProfessorReplyOutput::class,
            provider: ProfessorReplyProvider::class,
        ),
        // Réplica del docente: la publica un administrador después de hablar con
        // él y acreditar su identidad. El docente nunca escribe aquí.
        new Put(
            uriTemplate: '/admin/professor_subjects/{id}/reply',
            security: "is_granted('ROLE_ADMIN')",
            input: ProfessorReplyInput::class,
            output: ProfessorReplyOutput::class,
            processor: ProfessorReplyProcessor::class,
        ),
        new Delete(
            uriTemplate: '/admin/professor_subjects/{id}/reply',
            security: "is_granted('ROLE_ADMIN')",
            processor: ProfessorReplyDeleteProcessor::class,
        ),
        new Post(security: "is_granted('ROLE_USER')", processor: ProfessorSubjectProcessor::class),
        new Post(
            uriTemplate: '/professor_subjects/{id}/moderate',
            status: 200,
            security: "is_granted('ROLE_ADMIN')",
            input: CatalogModerationInput::class,
            processor: CatalogModerationProcessor::class,
        ),
    ],
)]
class ProfessorSubject implements CatalogItem
{
    /** Con menos reseñas que estas, la web avisa de que la media es poco fiable. */
    public const int FEW_REVIEWS = 5;

    #[ORM\Id, ORM\Column(type: 'uuid', unique: true)]
    #[ORM\GeneratedValue(strategy: 'NONE')]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Professor::class, inversedBy: 'professorSubjects')]
    // NO ACTION en vez de RESTRICT: ver comentario en Degree::$university
    // sobre por qué RESTRICT produce un SQLSTATE que Doctrine no traduce.
    #[ORM\JoinColumn(nullable: false, onDelete: 'NO ACTION')]
    #[Assert\NotNull]
    private Professor $professor;

    #[ORM\ManyToOne(targetEntity: Subject::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'NO ACTION')]
    #[Assert\NotNull]
    private Subject $subject;

    // Agregado interno: solo lo escribe ReviewAggregate y no se serializa.
    #[ORM\Column(name: 'review_count', options: ['default' => 0])]
    #[ApiProperty(readable: false, writable: false)]
    private int $reviewCount = 0;

    #[ORM\Column(name: 'sum_score_global', options: ['default' => 0])]
    #[ApiProperty(readable: false, writable: false)]
    private int $sumScoreGlobal = 0;

    // Réplica del docente. Se lee en /professors/{id}/summary, no aquí.
    #[ORM\Column(name: 'reply_text', type: 'text', nullable: true)]
    #[ApiProperty(readable: false, writable: false)]
    private ?string $replyText = null;

    #[ORM\Column(name: 'reply_published_at', nullable: true)]
    #[ApiProperty(readable: false, writable: false)]
    private ?\DateTimeImmutable $replyPublishedAt = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'reply_published_by_id', nullable: true, onDelete: 'SET NULL')]
    #[ApiProperty(readable: false, writable: false)]
    private ?User $replyPublishedBy = null;
    #[ORM\Column(length: 20, enumType: CatalogStatus::class, options: ['default' => 'published'])]
    #[ApiProperty(writable: false)]
    private CatalogStatus $status = CatalogStatus::Published;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'created_by_id', nullable: true, onDelete: 'NO ACTION')]
    #[ApiProperty(writable: false, security: "is_granted('ROLE_ADMIN') or (user and object?.getCreatedBy() === user)")]
    private ?User $createdBy = null;

    public function __construct()
    {
        $this->id = Uuid::v7();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getProfessor(): Professor
    {
        return $this->professor;
    }

    public function setProfessor(Professor $professor): static
    {
        $this->professor = $professor;

        return $this;
    }

    public function getSubject(): Subject
    {
        return $this->subject;
    }

    public function setSubject(Subject $subject): static
    {
        $this->subject = $subject;

        return $this;
    }

    public function getStatus(): CatalogStatus
    {
        return $this->status;
    }

    public function setStatus(CatalogStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getReviewCount(): int
    {
        return $this->reviewCount;
    }

    public function getSumScoreGlobal(): int
    {
        return $this->sumScoreGlobal;
    }

    /** ¿Está aprobado el vínculo y todo aquello de lo que cuelga? */
    #[ApiProperty(readable: false)]
    public function isPublic(): bool
    {
        return CatalogStatus::Published === $this->status
            && CatalogStatus::Published === $this->subject->getStatus()
            && CatalogStatus::Published === $this->subject->getDegree()->getStatus();
    }

    /**
     * Qué impide que se vean las reseñas de esta pareja: 'public' si nada,
     * 'pending' si falta aprobar algo, o la parte retirada ('professor',
     * 'degree', 'subject' o 'link'). Manda lo retirado: ya no va a aprobarse.
     */
    #[ApiProperty(readable: false)]
    public function getAvailability(): string
    {
        $professor = $this->professor->getStatus();
        $parts = ['degree' => $this->subject->getDegree()->getStatus(), 'subject' => $this->subject->getStatus(), 'link' => $this->status];

        if (ProfessorStatus::Hidden === $professor || ProfessorStatus::Rejected === $professor) {
            return 'professor';
        }
        if (false !== $withdrawn = array_search(CatalogStatus::Rejected, $parts, true)) {
            return $withdrawn;
        }

        return ProfessorStatus::Pending === $professor || \in_array(CatalogStatus::Pending, $parts, true) ? 'pending' : 'public';
    }

    /**
     * Los tres mutadores siguientes son O(1) y viajan en el mismo flush() que
     * la reseña. No llamarlos directamente: ver ReviewAggregate.
     */
    public function addReviewScore(int $score): static
    {
        $this->sumScoreGlobal += $score;
        ++$this->reviewCount;

        return $this;
    }

    public function getCreatedBy(): ?User
    {
        return $this->createdBy;
    }

    public function setCreatedBy(?User $createdBy): static
    {
        $this->createdBy = $createdBy;

        return $this;
    }

    public function removeReviewScore(int $score): static
    {
        $this->sumScoreGlobal -= $score;
        --$this->reviewCount;

        return $this;
    }

    public function applyReviewScoreDelta(int $delta): static
    {
        $this->sumScoreGlobal += $delta;

        return $this;
    }

    /** Solo para app:professors:recalculate-aggregates. */
    public function resetAggregate(int $sumScoreGlobal, int $reviewCount): static
    {
        $this->sumScoreGlobal = $sumScoreGlobal;
        $this->reviewCount = $reviewCount;

        return $this;
    }

    public function getReplyText(): ?string
    {
        return $this->replyText;
    }

    public function getReplyPublishedAt(): ?\DateTimeImmutable
    {
        return $this->replyPublishedAt;
    }

    public function getReplyPublishedBy(): ?User
    {
        return $this->replyPublishedBy;
    }

    public function publishReply(string $text, User $admin): static
    {
        $this->replyText = $text;
        $this->replyPublishedAt = new \DateTimeImmutable();
        $this->replyPublishedBy = $admin;

        return $this;
    }

    public function clearReply(): static
    {
        $this->replyText = null;
        $this->replyPublishedAt = null;
        $this->replyPublishedBy = null;

        return $this;
    }
}
