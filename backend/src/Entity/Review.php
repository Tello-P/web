<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use App\ApiResource\ReviewOutput;
use App\Repository\ReviewRepository;
use App\State\ReviewOutputProvider;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

// PARCIAL (creada en I1.4): solo lleva los campos que necesitan ReviewVoter y
// ReviewOutput. Sprint 3 (I3.1) añade la relación con Professor_Subject, el
// constraint único anti-spam (user+professor+subject), academic_year,
// status y soft-delete (deleted_at). Sin operaciones de escritura todavía:
// las reglas de creación (cooldown, una reseña por profesor+asignatura)
// pertenecen a I3.1.
#[ORM\Entity(repositoryClass: ReviewRepository::class)]
#[ORM\Table(name: 'review')]
#[ApiResource(
    operations: [
        new Get(provider: ReviewOutputProvider::class),
        new GetCollection(provider: ReviewOutputProvider::class),
    ],
    output: ReviewOutput::class,
    normalizationContext: ['groups' => ['review:read']],
)]
class Review
{
    #[ORM\Id, ORM\Column(type: 'uuid', unique: true)]
    #[ORM\GeneratedValue(strategy: 'NONE')]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false)]
    private User $user;

    #[ORM\Column]
    private int $scoreGlobal = 0;

    #[ORM\Column]
    private int $scoreEase = 0;

    #[ORM\Column]
    private int $scoreLearning = 0;

    #[ORM\Column(type: 'text')]
    private string $description = '';

    #[ORM\Column(type: 'text')]
    private string $tips = '';

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->id = Uuid::v7();
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function setUser(User $user): static
    {
        $this->user = $user;

        return $this;
    }

    public function getScoreGlobal(): int
    {
        return $this->scoreGlobal;
    }

    public function setScoreGlobal(int $scoreGlobal): static
    {
        $this->scoreGlobal = $scoreGlobal;

        return $this;
    }

    public function getScoreEase(): int
    {
        return $this->scoreEase;
    }

    public function setScoreEase(int $scoreEase): static
    {
        $this->scoreEase = $scoreEase;

        return $this;
    }

    public function getScoreLearning(): int
    {
        return $this->scoreLearning;
    }

    public function setScoreLearning(int $scoreLearning): static
    {
        $this->scoreLearning = $scoreLearning;

        return $this;
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function setDescription(string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getTips(): string
    {
        return $this->tips;
    }

    public function setTips(string $tips): static
    {
        $this->tips = $tips;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
