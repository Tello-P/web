<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use App\Repository\UniversityRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

// Lectura abierta, escritura solo ROLE_ADMIN. Los dominios de correo que dan
// acceso viven en UniversityDomain y solo los ve un admin: publicarlos diría a
// cualquiera con qué correos se puede entrar.
#[ORM\Entity(repositoryClass: UniversityRepository::class)]
#[ORM\Table(name: 'university')]
#[UniqueEntity('name', message: 'Ya hay una universidad con ese nombre.')]
#[ApiResource(
    operations: [
        new GetCollection(order: ['name' => 'ASC', 'id' => 'ASC']),
        new Get(),
        new Post(security: "is_granted('ROLE_ADMIN')"),
        new Put(security: "is_granted('ROLE_ADMIN')"),
        new Delete(security: "is_granted('ROLE_ADMIN')"),
    ],
)]
class University
{
    #[ORM\Id, ORM\Column(type: 'uuid', unique: true)]
    #[ORM\GeneratedValue(strategy: 'NONE')]
    #[Groups(['user:read'])]
    private Uuid $id;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Groups(['user:read'])]
    private string $name = '';

    #[ORM\Column(length: 20)]
    #[Assert\NotBlank]
    #[Groups(['user:read'])]
    private string $acronym = '';

    // Fuera de la API: incluiría los grados todavía sin aprobar.
    /** @var Collection<int, Degree> */
    #[ORM\OneToMany(targetEntity: Degree::class, mappedBy: 'university')]
    #[ApiProperty(readable: false, writable: false)]
    private Collection $degrees;

    public function __construct()
    {
        $this->id = Uuid::v7();
        $this->degrees = new ArrayCollection();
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

    public function getAcronym(): string
    {
        return $this->acronym;
    }

    public function setAcronym(string $acronym): static
    {
        $this->acronym = $acronym;

        return $this;
    }

    /**
     * @return Collection<int, Degree>
     */
    public function getDegrees(): Collection
    {
        return $this->degrees;
    }
}
