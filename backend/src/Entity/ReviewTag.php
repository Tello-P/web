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
// "active" en vez de borrado físico: un tag usado por alguna Review no puede
// eliminarse (FK NO ACTION de review_tag_pivot -> 409, mapeado en
// api_platform.yaml). Al desactivarlo deja de ofrecerse
// (ReviewTagVisibilityExtension) y ninguna reseña puede añadirlo, pero las que
// ya lo llevan lo conservan, también al editarse (ReviewProcessor).
#[ORM\Entity(repositoryClass: ReviewTagRepository::class)]
#[ORM\Table(name: 'review_tag')]
#[ApiResource(
    operations: [
        // Sin paginar: el formulario de reseña necesita el catálogo entero, y
        // es corto porque solo lo amplía un administrador.
        new GetCollection(paginationEnabled: false, order: ['name' => 'ASC']),
        new Get(),
        new Post(security: "is_granted('ROLE_ADMIN')"),
        new Put(security: "is_granted('ROLE_ADMIN')"),
        new Delete(security: "is_granted('ROLE_ADMIN')"),
    ],
)]
class ReviewTag
{
    public const string IRI_PATTERN = '#^/api/review_tags/[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$#D';

    #[ORM\Id, ORM\Column(type: 'uuid', unique: true)]
    #[ORM\GeneratedValue(strategy: 'NONE')]
    private Uuid $id;

    #[ORM\Column(length: 100, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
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
