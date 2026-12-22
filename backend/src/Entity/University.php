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
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

// COMPLETA en Sprint 2 (I2.1): acronym, ApiResource (lectura abierta,
// escritura solo ROLE_ADMIN) y la relación 1-N con Degree.
// emailDomain solo lo ve un admin (ApiProperty security): es el dato que
// usa UniversityEmailValidator para decidir quién puede registrarse, y
// exponerlo permitiría enumerar qué dominios son válidos para atacar el
// registro. Mismo principio de "anonimato por ausencia" que User::$email.
#[ORM\Entity(repositoryClass: UniversityRepository::class)]
#[ORM\Table(name: 'university')]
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
    private Uuid $id;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    private string $name = '';

    #[ORM\Column(length: 20)]
    #[Assert\NotBlank]
    private string $acronym = '';

    #[ORM\Column(name: 'email_domain', length: 255, unique: true)]
    #[Assert\NotBlank]
    // Solo admin: sin leerlo, editar una universidad obligaba a reescribirlo.
    #[ApiProperty(security: "is_granted('ROLE_ADMIN')")]
    private string $emailDomain = '';

    /** @var Collection<int, Degree> */
    #[ORM\OneToMany(targetEntity: Degree::class, mappedBy: 'university')]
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

    public function getEmailDomain(): string
    {
        return $this->emailDomain;
    }

    public function setEmailDomain(string $emailDomain): static
    {
        $this->emailDomain = $emailDomain;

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
