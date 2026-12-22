<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use App\ApiResource\DataRequestInput;
use App\ApiResource\DataRequestResolutionInput;
use App\Enum\DataRequestStatus;
use App\Enum\DataRequestType;
use App\Repository\DataRequestRepository;
use App\State\DataRequestProcessor;
use App\State\DataRequestResolutionProcessor;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

// Sprint 5, I5.2: circuito de derechos RGPD del profesor reseñado (no
// necesariamente tiene cuenta App\Entity\User, de ahí requesterName/Email en
// texto y professor opcional — ver DataRequestProcessor sobre cómo se
// resuelve/exige antes de poder marcar `resolved`).
//
// Matriz de transiciones (ver DataRequestResolutionProcessor):
//   pending   -> in_review, rejected
//   in_review -> resolved, rejected, pending (reversión manual auditada)
//   resolved / rejected -> terminales, cualquier transición -> 409.
//
// Quien envía el formulario recibe solo id, tipo, estado y fechas: devolver el
// professor resuelto diría si existe una ficha que no es pública.
#[ORM\Entity(repositoryClass: DataRequestRepository::class)]
#[ORM\Table(name: 'data_request')]
#[ApiResource(
    operations: [
        // order: slaDeadline ASC (Sprint 5, I5.2) - cola priorizada por
        // urgencia, lo más cercano a vencer primero.
        new GetCollection(security: "is_granted('ROLE_ADMIN')", order: ['slaDeadline' => 'ASC', 'id' => 'ASC']),
        new Get(security: "is_granted('ROLE_ADMIN')"),
        // Público, sin auth (PUBLIC_ACCESS expresado por la ausencia de
        // `security`, igual que University/Professor en GetCollection):
        // el profesor reseñado no tiene por qué tener cuenta de usuario.
        new Post(input: DataRequestInput::class, processor: DataRequestProcessor::class),
        new Post(
            uriTemplate: '/data_requests/{id}/resolve',
            status: 200,
            input: DataRequestResolutionInput::class,
            security: "is_granted('ROLE_ADMIN')",
            processor: DataRequestResolutionProcessor::class,
        ),
    ],
)]
class DataRequest
{
    #[ORM\Id, ORM\Column(type: 'uuid', unique: true)]
    #[ORM\GeneratedValue(strategy: 'NONE')]
    private Uuid $id;

    #[ORM\Column(length: 20, enumType: DataRequestType::class)]
    #[ApiProperty(writable: false)]
    private DataRequestType $type;

    #[ORM\Column(name: 'requester_name', length: 200)]
    #[ApiProperty(writable: false, security: "is_granted('ROLE_ADMIN')")]
    private string $requesterName = '';

    #[ORM\Column(name: 'requester_email', length: 180)]
    #[ApiProperty(writable: false, security: "is_granted('ROLE_ADMIN')")]
    private string $requesterEmail = '';

    // SET NULL, no NO ACTION: a diferencia de Report (donde el contenido
    // denunciado siempre existe ya), aquí el profesor puede no haberse
    // podido identificar todavía (ver el comentario de la regla en
    // DataRequestResolutionProcessor) — y aunque exista, no debe bloquear
    // el borrado administrativo de la ficha del profesor en otro flujo.
    #[ORM\ManyToOne(targetEntity: Professor::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    #[ApiProperty(writable: false, security: "is_granted('ROLE_ADMIN')")]
    private ?Professor $professor = null;

    #[ORM\Column(length: 20, enumType: DataRequestStatus::class)]
    #[ApiProperty(writable: false)]
    private DataRequestStatus $status = DataRequestStatus::Pending;

    #[ORM\Column(name: 'sla_deadline')]
    #[ApiProperty(writable: false)]
    private \DateTimeImmutable $slaDeadline;

    #[ORM\Column(name: 'requester_message', type: 'text', nullable: true)]
    #[ApiProperty(writable: false, security: "is_granted('ROLE_ADMIN')")]
    private ?string $requesterMessage = null;

    #[ORM\Column(name: 'resolution_note', type: 'text', nullable: true)]
    #[ApiProperty(writable: false, security: "is_granted('ROLE_ADMIN')")]
    private ?string $resolutionNote = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'resolved_by_id', nullable: true, onDelete: 'SET NULL')]
    #[ApiProperty(writable: false, security: "is_granted('ROLE_ADMIN')")]
    private ?User $resolvedBy = null;

    #[ORM\Column(name: 'identity_verified_at', nullable: true)]
    #[ApiProperty(writable: false, security: "is_granted('ROLE_ADMIN')")]
    private ?\DateTimeImmutable $identityVerifiedAt = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'identity_verified_by_id', nullable: true, onDelete: 'SET NULL')]
    #[ApiProperty(writable: false, security: "is_granted('ROLE_ADMIN')")]
    private ?User $identityVerifiedBy = null;

    #[ORM\Column]
    #[ApiProperty(writable: false)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'resolved_at', nullable: true)]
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

    public function getType(): DataRequestType
    {
        return $this->type;
    }

    public function setType(DataRequestType $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function getRequesterName(): string
    {
        return $this->requesterName;
    }

    public function setRequesterName(string $requesterName): static
    {
        $this->requesterName = $requesterName;

        return $this;
    }

    public function getRequesterEmail(): string
    {
        return $this->requesterEmail;
    }

    public function setRequesterEmail(string $requesterEmail): static
    {
        $this->requesterEmail = $requesterEmail;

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

    public function getStatus(): DataRequestStatus
    {
        return $this->status;
    }

    public function setStatus(DataRequestStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getSlaDeadline(): \DateTimeImmutable
    {
        return $this->slaDeadline;
    }

    public function setSlaDeadline(\DateTimeImmutable $slaDeadline): static
    {
        $this->slaDeadline = $slaDeadline;

        return $this;
    }

    public function getRequesterMessage(): ?string
    {
        return $this->requesterMessage;
    }

    public function setRequesterMessage(?string $requesterMessage): static
    {
        $this->requesterMessage = $requesterMessage;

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

    public function getIdentityVerifiedAt(): ?\DateTimeImmutable
    {
        return $this->identityVerifiedAt;
    }

    public function setIdentityVerifiedAt(?\DateTimeImmutable $identityVerifiedAt): static
    {
        $this->identityVerifiedAt = $identityVerifiedAt;

        return $this;
    }

    public function getIdentityVerifiedBy(): ?User
    {
        return $this->identityVerifiedBy;
    }

    public function setIdentityVerifiedBy(?User $identityVerifiedBy): static
    {
        $this->identityVerifiedBy = $identityVerifiedBy;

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
