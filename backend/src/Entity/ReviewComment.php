<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use App\ApiResource\ReviewCommentInput;
use App\ApiResource\ReviewCommentModerationInput;
use App\Enum\ReviewStatus;
use App\Repository\ReviewCommentRepository;
use App\State\ReviewCommentModerationProcessor;
use App\State\ReviewCommentProcessor;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

// Sprint 3 (I3.4). user NUNCA lleva #[Groups] (mismo principio de anonimato
// por ausencia que User::$email/University::$emailDomain): la única
// identidad pública es authorUsername, una propiedad virtual que delega en
// $user->getUsername() sin serializar nunca la relación completa. review y
// user son ApiProperty(writable: false) para que ni Put pueda mover un
// comentario a otra reseña ni cambiar su autor; el Post usa ReviewCommentInput
// + ReviewCommentProcessor, que toma el autor del token, no del body.
#[ORM\Entity(repositoryClass: ReviewCommentRepository::class)]
#[ORM\Table(name: 'review_comment')]
#[ApiResource(
    operations: [
        new GetCollection(order: ['id' => 'ASC']),
        new Get(),
        new Post(security: "is_granted('ROLE_USER')", processor: ReviewCommentProcessor::class, input: ReviewCommentInput::class),
        // input + processor también en Put: ver el docblock de
        // ReviewCommentProcessor sobre por qué el PersistProcessor estándar
        // de API Platform revienta aquí con review/user writable: false.
        new Put(security: "is_granted('EDIT', object)", processor: ReviewCommentProcessor::class, input: ReviewCommentInput::class),
        new Delete(security: "is_granted('DELETE', object)"),
        // Moderación sin borrado, igual que en Review: ocultar es
        // reversible y deja el rastro para revisarlo; borrar no.
        new Post(
            uriTemplate: '/review_comments/{id}/moderate',
            status: 200,
            input: ReviewCommentModerationInput::class,
            security: "is_granted('ROLE_ADMIN')",
            processor: ReviewCommentModerationProcessor::class,
        ),
    ],
    normalizationContext: ['groups' => ['comment:read']],
)]
class ReviewComment
{
    #[ORM\Id, ORM\Column(type: 'uuid', unique: true)]
    #[ORM\GeneratedValue(strategy: 'NONE')]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Review::class)]
    // NO ACTION en vez de RESTRICT: ver comentario en Degree::$university.
    #[ORM\JoinColumn(nullable: false, onDelete: 'NO ACTION')]
    #[ApiProperty(writable: false)]
    private Review $review;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false)]
    #[ApiProperty(writable: false)]
    private User $user;

    // Longitud acotada: era un `text` con solo NotBlank, así que una sola
    // petición podía dejar megabytes de prosa en una página pública sobre una
    // persona con nombre y apellidos. 1000 caracteres dan de sobra para un
    // comentario y ponen techo al abuso y al coste de servirlo.
    #[ORM\Column(type: 'text')]
    #[Assert\NotBlank]
    #[Assert\Length(max: 1000, maxMessage: 'Un comentario no puede pasar de {{ limit }} caracteres.')]
    #[Groups(['comment:read'])]
    private string $content = '';

    #[ORM\Column(length: 20, enumType: ReviewStatus::class, options: ['default' => 'published'])]
    #[ApiProperty(writable: false)]
    #[Groups(['comment:read'])]
    private ReviewStatus $status = ReviewStatus::Published;

    #[ORM\Column]
    #[ApiProperty(writable: false)]
    #[Groups(['comment:read'])]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->id = Uuid::v7();
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getStatus(): ReviewStatus
    {
        return $this->status;
    }

    public function hide(): static
    {
        $this->status = ReviewStatus::Hidden;

        return $this;
    }

    public function restore(): static
    {
        $this->status = ReviewStatus::Published;

        return $this;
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

    public function getContent(): string
    {
        return $this->content;
    }

    public function setContent(string $content): static
    {
        $this->content = $content;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    #[Groups(['comment:read'])]
    public function getAuthorUsername(): string
    {
        return $this->user->getUsername();
    }
}
