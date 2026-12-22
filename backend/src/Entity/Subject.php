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
use App\Repository\SubjectRepository;
use App\State\SubjectProcessor;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

// Creada en Sprint 2 (I2.1). Mismo esquema de seguridad que Degree:
// creación abierta a ROLE_USER, edición/borrado solo ROLE_ADMIN hasta
// Sprint 4.
//
// Sprint 4 (extra, flujo de edición propio): mismo esquema que Degree —
// quien crea un Subject puede editarlo él mismo (SubjectVoter::EDIT),
// DELETE se queda admin-only, createdBy nullable para filas legacy.
#[ORM\Entity(repositoryClass: SubjectRepository::class)]
#[ORM\Table(name: 'subject')]
#[ApiFilter(SearchFilter::class, properties: ['degree' => 'exact'])]
#[ApiResource(
    order: ['year' => 'ASC', 'name' => 'ASC'],
    operations: [
        new GetCollection(order: ['name' => 'ASC', 'id' => 'ASC']),
        new Get(),
        new Post(security: "is_granted('ROLE_USER')", processor: SubjectProcessor::class),
        // processor propio también en Put: mismo problema que en Degree
        // (ver su comentario) con la propiedad no-nullable sin default
        // $degree.
        new Put(security: "is_granted('EDIT', object)", processor: SubjectProcessor::class),
        new Delete(security: "is_granted('ROLE_ADMIN')"),
    ],
)]
class Subject
{
    #[ORM\Id, ORM\Column(type: 'uuid', unique: true)]
    #[ORM\GeneratedValue(strategy: 'NONE')]
    private Uuid $id;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    private string $name = '';

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'created_by_id', nullable: true, onDelete: 'NO ACTION')]
    #[ApiProperty(writable: false)]
    private ?User $createdBy = null;

    #[ORM\Column]
    #[Assert\Positive]
    private int $year = 1;

    #[ORM\ManyToOne(targetEntity: Degree::class, inversedBy: 'subjects')]
    // NO ACTION en vez de RESTRICT: ver comentario equivalente en Degree::$university.
    #[ORM\JoinColumn(nullable: false, onDelete: 'NO ACTION')]
    private Degree $degree;

    public function __construct()
    {
        $this->id = Uuid::v7();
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

    public function getYear(): int
    {
        return $this->year;
    }

    public function setYear(int $year): static
    {
        $this->year = $year;

        return $this;
    }

    public function getDegree(): Degree
    {
        return $this->degree;
    }

    public function setDegree(Degree $degree): static
    {
        $this->degree = $degree;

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
