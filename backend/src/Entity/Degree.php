<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use App\Repository\DegreeRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

// Creada en Sprint 2 (I2.1). Creación abierta a cualquier ROLE_USER
// autenticado; edición/borrado restringidos a ROLE_ADMIN (consistente con
// University y Professor — evita vandalismo de UGC sin control hasta que
// Sprint 4 defina un flujo de edición propio).
#[ORM\Entity(repositoryClass: DegreeRepository::class)]
#[ORM\Table(name: 'degree')]
#[ApiResource(
    operations: [
        new GetCollection(),
        new Get(),
        new Post(security: "is_granted('ROLE_USER')"),
        new Put(security: "is_granted('ROLE_ADMIN')"),
        new Delete(security: "is_granted('ROLE_ADMIN')"),
    ],
)]
class Degree
{
    #[ORM\Id, ORM\Column(type: 'uuid', unique: true)]
    #[ORM\GeneratedValue(strategy: 'NONE')]
    private Uuid $id;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    private string $name = '';

    #[ORM\ManyToOne(targetEntity: University::class, inversedBy: 'degrees')]
    // NO ACTION en vez de RESTRICT: en PostgreSQL, RESTRICT lanza SQLSTATE
    // 23001 (restrict_violation), que Doctrine's ExceptionConverter no
    // traduce a una subclase reconocida (cae a DriverException genérico,
    // sin mapeo posible a 409). NO ACTION sin DEFERRABLE bloquea el borrado
    // exactamente igual (semántica idéntica aquí), pero lanza SQLSTATE
    // 23503 (foreign_key_violation), que SÍ se traduce a
    // ForeignKeyConstraintViolationException -> 409 vía exception_to_status.
    #[ORM\JoinColumn(nullable: false, onDelete: 'NO ACTION')]
    private University $university;

    /** @var Collection<int, Subject> */
    #[ORM\OneToMany(targetEntity: Subject::class, mappedBy: 'degree')]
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

    /**
     * @return Collection<int, Subject>
     */
    public function getSubjects(): Collection
    {
        return $this->subjects;
    }
}
