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
use App\Enum\CatalogStatus;
use App\Repository\DegreeRepository;
use App\State\CatalogModerationProcessor;
use App\State\DegreeProcessor;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

// Creada en Sprint 2 (I2.1). Creación abierta a cualquier ROLE_USER
// autenticado; edición/borrado restringidos a ROLE_ADMIN (consistente con
// University y Professor) hasta Sprint 4.
//
// Lo que propone un usuario nace pending y solo lo ven él y los admins hasta
// que uno lo aprueba (CatalogVisibilityExtension).
//
// Sprint 4 (extra, flujo de edición propio): quien crea un Degree puede
// editarlo mientras siga pending (DegreeVoter::EDIT), no solo ROLE_ADMIN. DELETE se
// queda admin-only a propósito: la integridad del catálogo académico ante
// borrados en cascada (ver el 409 si tiene Subjects) no cambia. createdBy
// es nullable porque filas previas a esta migración no tienen autor
// conocido — DegreeVoter trata createdBy === null como "solo ROLE_ADMIN
// puede editarla", sin rama especial.
#[ORM\Entity(repositoryClass: DegreeRepository::class)]
#[ORM\Table(name: 'degree')]
#[ApiFilter(SearchFilter::class, properties: ['university' => 'exact'])]
#[ApiResource(
    order: ['name' => 'ASC'],
    operations: [
        new GetCollection(order: ['name' => 'ASC', 'id' => 'ASC']),
        new Get(),
        new Post(security: "is_granted('ROLE_USER')", validationContext: ['groups' => ['Default', 'create']], processor: DegreeProcessor::class),
        // processor propio también en Put (no el PersistProcessor por
        // defecto): un PUT que solo envía {"name": "..."} (sin university)
        // hace que PersistProcessor reviente leyendo por reflexión la
        // propiedad no-nullable sin default $university sobre el objeto
        // deserializado — mismo problema que ReviewComment::$review/$user
        // en Sprint 3, ver ReviewCommentProcessor. DegreeProcessor solo
        // toca $data->getName() en el camino de edición.
        new Put(security: "is_granted('EDIT', object)", processor: DegreeProcessor::class),
        new Delete(security: "is_granted('ROLE_ADMIN')"),
        new Post(
            uriTemplate: '/degrees/{id}/moderate',
            status: 200,
            security: "is_granted('ROLE_ADMIN')",
            input: CatalogModerationInput::class,
            processor: CatalogModerationProcessor::class,
        ),
    ],
)]
class Degree implements CatalogItem
{
    #[ORM\Id, ORM\Column(type: 'uuid', unique: true)]
    #[ORM\GeneratedValue(strategy: 'NONE')]
    private Uuid $id;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    private string $name = '';

    #[ORM\Column(length: 20, enumType: CatalogStatus::class, options: ['default' => 'published'])]
    #[ApiProperty(writable: false)]
    private CatalogStatus $status = CatalogStatus::Published;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'created_by_id', nullable: true, onDelete: 'NO ACTION')]
    #[ApiProperty(writable: false, security: "is_granted('ROLE_ADMIN') or (user and object?.getCreatedBy() === user)")]
    private ?User $createdBy = null;

    #[ORM\ManyToOne(targetEntity: University::class, inversedBy: 'degrees')]
    // NO ACTION en vez de RESTRICT: en PostgreSQL, RESTRICT lanza SQLSTATE
    // 23001 (restrict_violation), que Doctrine's ExceptionConverter no
    // traduce a una subclase reconocida (cae a DriverException genérico,
    // sin mapeo posible a 409). NO ACTION sin DEFERRABLE bloquea el borrado
    // exactamente igual (semántica idéntica aquí), pero lanza SQLSTATE
    // 23503 (foreign_key_violation), que SÍ se traduce a
    // ForeignKeyConstraintViolationException -> 409 vía exception_to_status.
    #[ORM\JoinColumn(nullable: false, onDelete: 'NO ACTION')]
    #[Assert\NotNull(groups: ['create'])]
    private University $university;

    /** @var Collection<int, Subject> */
    #[ORM\OneToMany(targetEntity: Subject::class, mappedBy: 'degree')]
    // Fuera de la API: incluiría las asignaturas todavía sin aprobar.
    #[ApiProperty(readable: false, writable: false)]
    private Collection $subjects;

    public function __construct()
    {
        $this->id = Uuid::v7();
        $this->subjects = new ArrayCollection();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getUniversity(): University
    {
        return $this->university;
    }

    public function setUniversity(University $university): static
    {
        $this->university = $university;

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

    /**
     * @return Collection<int, Subject>
     */
    public function getSubjects(): Collection
    {
        return $this->subjects;
    }
}
