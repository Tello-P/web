<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use App\ApiResource\ReportInput;
use App\ApiResource\ReportResolutionInput;
use App\Enum\ReportReason;
use App\Enum\ReportStatus;
use App\Repository\ReportRepository;
use App\State\ReportProcessor;
use App\State\ReportResolutionProcessor;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

// Sprint 5, I5.1: denuncia sobre una Review O un Professor (nunca ambos, ni
// ninguno — ver ExactlyOneReportTarget). Cuatro capas anti-abuso/auditoría:
//
// 1) CHECK a nivel BD (en la migración) además del validador Symfony: el
//    validador da un 422 con mensaje claro en el camino normal, el CHECK es
//    la garantía dura si algo (una migración de datos, un bug futuro)
//    saltara la validación de aplicación.
// 2) Índices únicos parciales (reporter_id, review_id)/(reporter_id,
//    professor_id) WHERE status='pending' AND <fk> IS NOT NULL: evitan que
//    el mismo reporter denuncie el mismo contenido dos veces mientras la
//    primera denuncia sigue pendiente. El IS NOT NULL es necesario porque
//    Postgres no colisiona NULLs entre sí — sin él el índice indexaría
//    también filas del otro tipo de FK sin aportar unicidad real.
// 3) Race condition: el ÚNICO índice parcial es la barrera real (ver
//    ReportProcessor, que captura UniqueConstraintViolationException -> 409
//    exactamente como ReviewProcessor::createOrCooldown, I3.2).
// 4) reasonOtherText: condicional a reason=otro (ver ConditionalReasonText).
#[ORM\Entity(repositoryClass: ReportRepository::class)]
#[ORM\Table(name: 'report')]
#[ApiResource(
    operations: [
        new GetCollection(security: "is_granted('ROLE_ADMIN')", order: ['createdAt' => 'ASC', 'id' => 'ASC']),
        new Get(security: "is_granted('ROLE_ADMIN')"),
        new Post(security: "is_granted('ROLE_USER')", input: ReportInput::class, processor: ReportProcessor::class),
        new Post(
            uriTemplate: '/reports/{id}/resolve',
            status: 200,
            input: ReportResolutionInput::class,
            security: "is_granted('ROLE_ADMIN')",
            processor: ReportResolutionProcessor::class,
        ),
    ],
)]
class Report
{
    #[ORM\Id, ORM\Column(type: 'uuid', unique: true)]
    #[ORM\GeneratedValue(strategy: 'NONE')]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Review::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'NO ACTION')]
    private ?Review $review = null;

    // Los comentarios son el único texto libre público del producto, así que
    // son justo lo que más falta hace poder denunciar; hasta ahora eran lo
    // único que no se podía.
    #[ORM\ManyToOne(targetEntity: ReviewComment::class)]
    #[ORM\JoinColumn(name: 'review_comment_id', nullable: true, onDelete: 'NO ACTION')]
    private ?ReviewComment $reviewComment = null;

    #[ORM\ManyToOne(targetEntity: Professor::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'NO ACTION')]
    private ?Professor $professor = null;

    #[ORM\ManyToOne(targetEntity: Subject::class)]
    #[ORM\JoinColumn(name: 'subject_id', nullable: true, onDelete: 'NO ACTION')]
    private ?Subject $subject = null;

    #[ORM\ManyToOne(targetEntity: Degree::class)]
    #[ORM\JoinColumn(name: 'degree_id', nullable: true, onDelete: 'NO ACTION')]
    private ?Degree $degree = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'target_user_id', nullable: true, onDelete: 'NO ACTION')]
    private ?User $targetUser = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'NO ACTION')]
    #[ApiProperty(writable: false)]
    private User $reporter;

    #[ORM\Column(length: 30, enumType: ReportReason::class)]
    #[ApiProperty(writable: false)]
    private ReportReason $reason;

    #[ORM\Column(name: 'reason_other_text', type: 'text', nullable: true)]
    #[ApiProperty(writable: false)]
    private ?string $reasonOtherText = null;

    #[ORM\Column(length: 20, enumType: ReportStatus::class)]
    #[ApiProperty(writable: false)]
    private ReportStatus $status = ReportStatus::Pending;

    #[ORM\Column(name: 'resolution_note', type: 'text', nullable: true)]
    #[ApiProperty(writable: false)]
    private ?string $resolutionNote = null;

    // SET NULL (no NO ACTION): a diferencia de reporter (nunca debería poder
    // borrarse sin romper la auditoría del propio reporter), un admin sí
    // puede darse de baja sin que eso bloquee borrar su cuenta — el report
    // ya resuelto solo pierde el nombre de quién lo resolvió.
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'resolved_by_id', nullable: true, onDelete: 'SET NULL')]
    #[ApiProperty(writable: false)]
    private ?User $resolvedBy = null;

    #[ORM\Column]
    #[ApiProperty(writable: false)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    #[ApiProperty(writable: false)]
    private ?\DateTimeImmutable $resolvedAt = null;

    public function __construct()
    {
        $this->id = Uuid::v7();
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getReview(): ?Review
    {
        return $this->review;
    }

    public function setReview(?Review $review): static
    {
        $this->review = $review;

        return $this;
    }

    public function getReviewComment(): ?ReviewComment
    {
        return $this->reviewComment;
    }

    public function setReviewComment(?ReviewComment $reviewComment): static
    {
        $this->reviewComment = $reviewComment;

        return $this;
    }

    public function getProfessor(): ?Professor
    {
        return $this->professor;
    }

    public function setProfessor(?Professor $professor): static
    {
        $this->professor = $professor;

        return $this;
    }

    public function getSubject(): ?Subject
    {
        return $this->subject;
    }

    public function setSubject(?Subject $subject): static
    {
        $this->subject = $subject;

        return $this;
    }

    public function getDegree(): ?Degree
    {
        return $this->degree;
    }

    public function setDegree(?Degree $degree): static
    {
        $this->degree = $degree;

        return $this;
    }

    public function getTargetUser(): ?User
    {
        return $this->targetUser;
    }

    public function setTargetUser(?User $targetUser): static
    {
        $this->targetUser = $targetUser;

        return $this;
    }

    public function getReporter(): User
    {
        return $this->reporter;
    }

    public function setReporter(User $reporter): static
    {
        $this->reporter = $reporter;

        return $this;
    }

    public function getReason(): ReportReason
    {
        return $this->reason;
    }

    public function setReason(ReportReason $reason): static
    {
        $this->reason = $reason;

        return $this;
    }

    public function getReasonOtherText(): ?string
    {
        return $this->reasonOtherText;
    }

    public function setReasonOtherText(?string $reasonOtherText): static
    {
        $this->reasonOtherText = $reasonOtherText;

        return $this;
    }

    public function getStatus(): ReportStatus
    {
        return $this->status;
    }

    public function setStatus(ReportStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getResolutionNote(): ?string
    {
        return $this->resolutionNote;
    }

    public function setResolutionNote(?string $resolutionNote): static
    {
        $this->resolutionNote = $resolutionNote;

        return $this;
    }

    public function getResolvedBy(): ?User
    {
        return $this->resolvedBy;
    }

    public function setResolvedBy(?User $resolvedBy): static
    {
        $this->resolvedBy = $resolvedBy;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getResolvedAt(): ?\DateTimeImmutable
    {
        return $this->resolvedAt;
    }

    public function setResolvedAt(?\DateTimeImmutable $resolvedAt): static
    {
        $this->resolvedAt = $resolvedAt;

        return $this;
    }
}
