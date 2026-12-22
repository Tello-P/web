<?php

namespace App\Entity;

use ApiPlatform\Doctrine\Orm\Filter\SearchFilter;
use ApiPlatform\Metadata\ApiFilter;
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use App\ApiResource\CatalogModerationInput;
use App\Enum\CatalogStatus;
use App\Repository\ProfessorSubjectRepository;
use App\State\CatalogModerationProcessor;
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

    public function getCreatedBy(): ?User
    {
        return $this->createdBy;
    }

    public function setCreatedBy(?User $createdBy): static
    {
        $this->createdBy = $createdBy;

        return $this;
    }
}
