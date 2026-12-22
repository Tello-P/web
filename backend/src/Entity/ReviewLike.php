<?php

namespace App\Entity;

use App\Repository\ReviewLikeRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

// Sprint 3 (I3.4). Deliberadamente SIN #[ApiResource]: la única forma de
// interactuar con esto es el toggle declarado en Review (POST
// /api/reviews/{publicId}/like, ver ReviewLikeToggleProcessor). Sin ningún
// GetCollection/Get no hay ninguna vía para listar qué usuario dio like a
// qué reseña — el constraint único [review_id, user_id] es la barrera dura
// contra duplicados, la ausencia de endpoints de lectura es la barrera
// contra la desanonimización.
#[ORM\Entity(repositoryClass: ReviewLikeRepository::class)]
#[ORM\Table(name: 'review_like')]
#[ORM\UniqueConstraint(name: 'uniq_review_like_review_user', columns: ['review_id', 'user_id'])]
class ReviewLike
{
    #[ORM\Id, ORM\Column(type: 'uuid', unique: true)]
    #[ORM\GeneratedValue(strategy: 'NONE')]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Review::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'NO ACTION')]
    private Review $review;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'NO ACTION')]
    private User $user;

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

    public function getReview(): Review
    {
        return $this->review;
    }

    public function setReview(Review $review): static
    {
        $this->review = $review;

        return $this;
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

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
