<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use App\Repository\ReviewTagRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

// Sprint 5, I5.3: catálogo cerrado de tags que un usuario elige al crear una
// Review, en vez de escribir texto libre (reduce superficie de abuso). CRUD
// restringido a ROLE_ADMIN igual que University (Sprint 2) — a diferencia de
// Degree/Subject, el catálogo no lo crean los usuarios.
//
// "active" en vez de borrado físico: un tag referenciado por alguna Review
// no puede eliminarse (la FK NO ACTION de la tabla de unión review_tag_pivot
// lo impide, ForeignKeyConstraintViolationException -> 409 ya mapeado
// globalmente en api_platform.yaml). Para retirarlo del catálogo sin romper
// reseñas existentes, un admin lo desactiva (PUT active=false): deja de
// ofrecerse en ReviewTagVisibilityExtension para no-admin, pero las Review
// que ya lo referencian lo conservan.
#[ORM\Entity(repositoryClass: ReviewTagRepository::class)]
#[ORM\Table(name: 'review_tag')]
#[ApiResource(
    operations: [
        new GetCollection(),
        new Get(),
        new Post(security: "is_granted('ROLE_ADMIN')"),
        new Put(security: "is_granted('ROLE_ADMIN')"),
        new Delete(security: "is_granted('ROLE_ADMIN')"),
    ],
)]
class ReviewTag
{
    #[ORM\Id, ORM\Column(type: 'uuid', unique: true)]
    #[ORM\GeneratedValue(strategy: 'NONE')]
    private Uuid $id;

    #[ORM\Column(length: 100, unique: true)]
    #[Assert\NotBlank]
    private string $name = '';

    #[ORM\Column]
    private bool $active = true;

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

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): static
    {
        $this->active = $active;

        return $this;
    }
}
