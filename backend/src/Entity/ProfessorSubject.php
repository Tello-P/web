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
use App\ApiResource\ProfessorReplyInput;
use App\ApiResource\ProfessorReplyOutput;
use App\Repository\ProfessorSubjectRepository;
use App\State\ProfessorReplyDeleteProcessor;
use App\State\ProfessorReplyProcessor;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

// Creada en Sprint 2 (I2.3). Pivote real profesor-asignatura: la futura
// Review (Sprint 3, I3.1) referenciará esta entidad, no FKs sueltas a
// Professor/Subject por separado. El constraint único [professor, subject]
// es la barrera dura contra duplicados; el 409 al violarlo lo traduce el
// exception_to_status global (config/packages/api_platform.yaml), no un
// State Processor propio — no hay processors de escritura en el proyecto
// todavía y esta asociación no necesita más lógica que un POST simple.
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
        new Post(security: "is_granted('ROLE_USER')"),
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
    ],
)]
class ProfessorSubject
{
    /**
     * Reseñas que tienen que contar en una pareja para que se vean su nota, sus
     * respuestas y las propias reseñas. Con menos, un docente podría deducir
     * quién ha escrito qué.
     */
    public const int MIN_PUBLIC_REVIEWS = 5;

    #[ORM\Id, ORM\Column(type: 'uuid', unique: true)]
    #[ORM\GeneratedValue(strategy: 'NONE')]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Professor::class, inversedBy: 'professorSubjects')]
    // NO ACTION en vez de RESTRICT: ver comentario en Degree::$university
    // sobre por qué RESTRICT produce un SQLSTATE que Doctrine no traduce.
    #[ORM\JoinColumn(nullable: false, onDelete: 'NO ACTION')]
    private Professor $professor;

    #[ORM\ManyToOne(targetEntity: Subject::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'NO ACTION')]
    private Subject $subject;

    // Agregado interno: solo lo escribe ReviewAggregate y nunca se serializa,
    // porque por debajo de MIN_PUBLIC_REVIEWS delataría una reseña suelta.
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

    public function getReviewCount(): int
    {
        return $this->reviewCount;
    }

    public function getSumScoreGlobal(): int
    {
        return $this->sumScoreGlobal;
    }

    /** ¿Tiene bastantes reseñas para enseñar sus cifras? */
    #[ApiProperty(readable: false)]
    public function hasPublicFigures(): bool
    {
        return $this->reviewCount >= self::MIN_PUBLIC_REVIEWS;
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
