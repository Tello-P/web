<?php

namespace App\Entity;

use ApiPlatform\Doctrine\Orm\Filter\SearchFilter;
use ApiPlatform\Metadata\ApiFilter;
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
use Doctrine\ORM\EntityNotFoundException;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

// Denuncia sobre exactamente un Professor, Subject, Degree o Review. Se puede
// presentar sin cuenta. Capas anti-abuso y de auditoría:
//
// 1) CHECK a nivel BD además del validador (ReportInput): uno solo de los cuatro.
// 2) Índices únicos parciales uniq_report_pending_* (reporter_id, <objetivo>)
//    WHERE status='pending': con cuenta, no se denuncia dos veces lo mismo
//    mientras siga pendiente. ReportProcessor captura la violación -> 409. Los
//    anónimos no tienen reporter, así que ahí frenan el límite por IP y el
//    honeypot.
// 3) El texto y el contacto son privados: fuera de administración, la API solo
//    devuelve id, motivo, estado y fecha (es la respuesta a quien denuncia).
#[ORM\Entity(repositoryClass: ReportRepository::class)]
#[ORM\Table(name: 'report')]
#[ApiFilter(SearchFilter::class, properties: ['status' => 'exact'])]
#[ApiResource(
    operations: [
        new GetCollection(security: "is_granted('ROLE_ADMIN')", order: ['createdAt' => 'ASC', 'id' => 'ASC']),
        new Get(security: "is_granted('ROLE_ADMIN')"),
        new Post(input: ReportInput::class, processor: ReportProcessor::class),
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

    // Sin leer: su IRI exige cargarla, y con la reseña borrada rompía el listado
    // entero. Para administración está getTarget().
    #[ORM\ManyToOne(targetEntity: Review::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'NO ACTION')]
    #[ApiProperty(readable: false, writable: false)]
    private ?Review $review = null;

    #[ORM\ManyToOne(targetEntity: Professor::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'NO ACTION')]
    #[ApiProperty(writable: false, security: "is_granted('ROLE_ADMIN')")]
    private ?Professor $professor = null;

    #[ORM\ManyToOne(targetEntity: Subject::class)]
    #[ORM\JoinColumn(name: 'subject_id', nullable: true, onDelete: 'NO ACTION')]
    #[ApiProperty(writable: false, security: "is_granted('ROLE_ADMIN')")]
    private ?Subject $subject = null;

    #[ORM\ManyToOne(targetEntity: Degree::class)]
    #[ORM\JoinColumn(name: 'degree_id', nullable: true, onDelete: 'NO ACTION')]
    #[ApiProperty(writable: false, security: "is_granted('ROLE_ADMIN')")]
    private ?Degree $degree = null;

    // null si se denunció sin cuenta.
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'NO ACTION')]
    #[ApiProperty(writable: false, security: "is_granted('ROLE_ADMIN')")]
    private ?User $reporter = null;

    // Solo para el acuse y el aviso de la decisión. No sale por la API ni para
    // un admin: junto a reporter, uniría una cuenta con un correo.
    #[ORM\Column(name: 'contact_email', length: 180, nullable: true)]
    #[ApiProperty(readable: false, writable: false)]
    private ?string $contactEmail = null;

    #[ORM\Column(length: 30, enumType: ReportReason::class)]
    #[ApiProperty(writable: false)]
    private ReportReason $reason;

    #[ORM\Column(name: 'reason_other_text', type: 'text', nullable: true)]
    #[ApiProperty(writable: false, security: "is_granted('ROLE_ADMIN')")]
    private ?string $reasonOtherText = null;

    #[ORM\Column(length: 20, enumType: ReportStatus::class)]
    #[ApiProperty(writable: false)]
    private ReportStatus $status = ReportStatus::Pending;

    #[ORM\Column(name: 'resolution_note', type: 'text', nullable: true)]
    #[ApiProperty(writable: false, security: "is_granted('ROLE_ADMIN')")]
    private ?string $resolutionNote = null;

    // SET NULL (no NO ACTION): a diferencia de reporter (nunca debería poder
    // borrarse sin romper la auditoría del propio reporter), un admin sí
    // puede darse de baja sin que eso bloquee borrar su cuenta — el report
    // ya resuelto solo pierde el nombre de quién lo resolvió.
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'resolved_by_id', nullable: true, onDelete: 'SET NULL')]
    #[ApiProperty(writable: false, security: "is_granted('ROLE_ADMIN')")]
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

    /**
     * Qué se denunció, para el historial: la IRI de una reseña deja de servir en
     * cuanto deja de ser pública.
     *
     * @return array{type: string, id: string, label: string, professorId?: string}|null
     */
    #[ApiProperty(writable: false, security: "is_granted('ROLE_ADMIN')")]
    public function getTarget(): ?array
    {
        if (null !== $this->review) {
            $target = ['type' => 'review', 'id' => (string) $this->review->getId(), 'label' => 'Reseña borrada por su autor'];
            try {
                $link = $this->review->getProfessorSubject();
            } catch (EntityNotFoundException) {
                // SoftDeleteFilter no deja cargar una reseña borrada.
                return $target;
            }

            return ['label' => sprintf('Reseña sobre %s en %s', $link->getProfessor()->getFullName(), $link->getSubject()->getName()), 'professorId' => (string) $link->getProfessor()->getId()] + $target;
        }

        return match (true) {
            null !== $this->professor => ['type' => 'professor', 'id' => (string) $this->professor->getId(), 'label' => $this->professor->getFullName(), 'professorId' => (string) $this->professor->getId()],
            null !== $this->subject => ['type' => 'subject', 'id' => (string) $this->subject->getId(), 'label' => $this->subject->getName()],
            null !== $this->degree => ['type' => 'degree', 'id' => (string) $this->degree->getId(), 'label' => $this->degree->getName()],
            default => null,
        };
    }

    public function setReview(?Review $review): static
    {
        $this->review = $review;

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

    public function getReporter(): ?User
    {
        return $this->reporter;
    }

    public function setReporter(?User $reporter): static
    {
        $this->reporter = $reporter;

        return $this;
    }

    public function getContactEmail(): ?string
    {
        return $this->contactEmail;
    }

    public function setContactEmail(?string $contactEmail): static
    {
        $this->contactEmail = $contactEmail;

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
