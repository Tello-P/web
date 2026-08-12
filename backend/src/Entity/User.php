<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use App\ApiResource\UserBanInput;
use App\ApiResource\UserUpdateInput;
use App\Repository\UserRepository;
use App\State\UserBanProcessor;
use App\State\UserUpdateProcessor;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Único recurso de salida pública del usuario es `username` (anonimato por ausencia:
 * email y password nunca llevan #[Groups], y el recurso fija normalizationContext
 * explícito para que API Platform no pueda exponer nada fuera de ese grupo).
 */
#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'app_user')]
#[UniqueEntity('email')]
#[UniqueEntity('username')]
#[ApiResource(
    operations: [
        // El censo completo de usuarios es material de admin: sin security
        // cualquiera podía paginar /api/users y quedarse con la lista de
        // todos los alias y sus UUID. Como ReviewOutput expone userId, eso
        // permitía además reconstruir el historial de reseñas de cada uno.
        // El item queda en ROLE_USER porque el front lo usa como IRI (por
        // ejemplo al denunciar a alguien), no para navegación pública.
        new Get(security: "is_granted('ROLE_USER')"),
        new GetCollection(security: "is_granted('ROLE_ADMIN')"),
        // Sprint 5, I5.1: ban/unban restringido a ROLE_ADMIN. No es un PUT
        // de User a propósito (mismo motivo que ReviewModerationInput): un
        // input mínimo con solo `action`, sin abrir el resto de campos del
        // usuario a edición admin.
        new Patch(
            input: UserUpdateInput::class,
            security: "is_granted('ROLE_USER') and object === user",
            processor: UserUpdateProcessor::class,
        ),
        new Post(
            uriTemplate: '/users/{id}/ban',
            status: 200,
            input: UserBanInput::class,
            security: "is_granted('ROLE_ADMIN')",
            processor: UserBanProcessor::class,
        ),
    ],
    normalizationContext: ['groups' => ['user:read']],
)]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id, ORM\Column(type: 'uuid', unique: true)]
    #[ORM\GeneratedValue(strategy: 'NONE')]
    private Uuid $id;

    // Email: SOLO uso interno de auth. Nunca en un grupo de salida.
    #[ORM\Column(length: 180, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Email]
    private string $email = '';

    // Username: alias público para el anonimato.
    #[ORM\Column(length: 50, unique: true)]
    #[Groups(['user:read'])]
    #[Assert\NotBlank]
    private string $username;

    #[ORM\Column]
    private string $password = '';

    /** @var list<string> */
    #[ORM\Column(type: 'json')]
    private array $roles = ['ROLE_USER'];

    #[ORM\Column]
    private bool $isVerified = false;

    #[ORM\Column]
    private bool $isBanned = false;

    // Auditoría del baneo (Sprint 5, I5.1): igual semántica que resolvedBy en
    // Report/DataRequest — SET NULL si se borra la cuenta del admin, el
    // registro histórico no debe romperse.
    #[ORM\ManyToOne(targetEntity: self::class)]
    #[ORM\JoinColumn(name: 'banned_by_id', nullable: true, onDelete: 'SET NULL')]
    #[ApiProperty(writable: false)]
    private ?User $bannedBy = null;

    #[ORM\Column(name: 'banned_at', nullable: true)]
    #[ApiProperty(writable: false)]
    private ?\DateTimeImmutable $bannedAt = null;

    // Token de verificación de email de un solo uso (I1.2). Se limpia tras el
    // primer uso correcto o al expirar; null significa "no hay verificación pendiente".
    #[ORM\Column(name: 'verification_token', length: 64, unique: true, nullable: true)]
    private ?string $verificationToken = null;

    #[ORM\Column(name: 'verification_token_expires_at', nullable: true)]
    private ?\DateTimeImmutable $verificationTokenExpiresAt = null;

    public function __construct()
    {
        $this->id = Uuid::v7();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function setEmail(string $email): static
    {
        $this->email = $email;

        return $this;
    }

    public function getUsername(): string
    {
        return $this->username;
    }

    public function setUsername(string $username): static
    {
        $this->username = $username;

        return $this;
    }

    public function getUserIdentifier(): string
    {
        // Invariante reforzado en runtime (no solo anotado) para que el tipo de
        // retorno cumpla con UserInterface::getUserIdentifier(): non-empty-string.
        if ('' === $this->email) {
            throw new \LogicException('User::$email no debe estar vacío al autenticar.');
        }

        return $this->email;
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    public function setPassword(string $password): static
    {
        $this->password = $password;

        return $this;
    }

    /**
     * @return list<string>
     */
    public function getRoles(): array
    {
        $roles = $this->roles;
        $roles[] = 'ROLE_USER';

        return array_values(array_unique($roles));
    }

    /**
     * @param list<string> $roles
     */
    public function setRoles(array $roles): static
    {
        $this->roles = $roles;

        return $this;
    }

    public function isVerified(): bool
    {
        return $this->isVerified;
    }

    public function setVerified(bool $isVerified): static
    {
        $this->isVerified = $isVerified;

        return $this;
    }

    public function isBanned(): bool
    {
        return $this->isBanned;
    }

    public function setBanned(bool $isBanned): static
    {
        $this->isBanned = $isBanned;

        return $this;
    }

    public function getBannedBy(): ?self
    {
        return $this->bannedBy;
    }

    public function getBannedAt(): ?\DateTimeImmutable
    {
        return $this->bannedAt;
    }

    public function ban(self $admin): static
    {
        $this->isBanned = true;
        $this->bannedBy = $admin;
        $this->bannedAt = new \DateTimeImmutable();

        return $this;
    }

    public function unban(): static
    {
        $this->isBanned = false;
        $this->bannedBy = null;
        $this->bannedAt = null;

        return $this;
    }

    public function eraseCredentials(): void
    {
        // No datos sensibles temporales que limpiar.
    }

    /**
     * Genera un nuevo token de verificación de un solo uso, válido 24h.
     */
    public function issueVerificationToken(): string
    {
        $token = bin2hex(random_bytes(32));
        $this->verificationToken = $token;
        $this->verificationTokenExpiresAt = new \DateTimeImmutable('+24 hours');

        return $token;
    }

    /**
     * Comprueba el token recibido contra el almacenado y su expiración, sin
     * filtrar información por temporización (hash_equals).
     */
    public function isVerificationTokenValid(string $token): bool
    {
        if (null === $this->verificationToken || null === $this->verificationTokenExpiresAt) {
            return false;
        }

        if ($this->verificationTokenExpiresAt < new \DateTimeImmutable()) {
            return false;
        }

        return hash_equals($this->verificationToken, $token);
    }

    public function clearVerificationToken(): static
    {
        $this->verificationToken = null;
        $this->verificationTokenExpiresAt = null;

        return $this;
    }
}
