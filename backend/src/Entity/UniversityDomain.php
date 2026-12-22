<?php

namespace App\Entity;

use ApiPlatform\Doctrine\Orm\Filter\SearchFilter;
use ApiPlatform\Metadata\ApiFilter;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use App\Enum\UniversityDomainKind;
use App\Repository\UniversityDomainRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Dominio de correo de una universidad y qué colectivo lo usa. Decide quién
 * puede registrarse, así que solo lo ve y lo edita un admin.
 */
#[ORM\Entity(repositoryClass: UniversityDomainRepository::class)]
#[ORM\Table(name: 'university_domain')]
#[ApiFilter(SearchFilter::class, properties: ['university' => 'exact'])]
#[ApiResource(
    operations: [
        new GetCollection(order: ['domain' => 'ASC']),
        new Get(),
        new Post(),
        new Put(),
        new Delete(),
    ],
    security: "is_granted('ROLE_ADMIN')",
)]
class UniversityDomain
{
    #[ORM\Id, ORM\Column(type: 'uuid', unique: true)]
    #[ORM\GeneratedValue(strategy: 'NONE')]
    private Uuid $id;

    #[ORM\Column(length: 255, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 255)]
    #[Assert\Regex(pattern: '/^[a-z0-9-]+(\.[a-z0-9-]+)+$/', message: 'Escribe solo el dominio, sin arroba: alumnos.universidad.es')]
    private string $domain = '';

    #[ORM\Column(length: 20, enumType: UniversityDomainKind::class)]
    private UniversityDomainKind $kind = UniversityDomainKind::Student;

    // Al borrar una universidad se van sus dominios, como cuando eran una columna.
    #[ORM\ManyToOne(targetEntity: University::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    #[Assert\NotNull]
    private ?University $university = null;

    public function __construct()
    {
        $this->id = Uuid::v7();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getDomain(): string
    {
        return $this->domain;
    }

    public function setDomain(string $domain): static
    {
        $this->domain = mb_strtolower(trim($domain));

        return $this;
    }

    public function getKind(): UniversityDomainKind
    {
        return $this->kind;
    }

    public function setKind(UniversityDomainKind $kind): static
    {
        $this->kind = $kind;

        return $this;
    }

    public function getUniversity(): ?University
    {
        return $this->university;
    }

    public function setUniversity(?University $university): static
    {
        $this->university = $university;

        return $this;
    }
}
