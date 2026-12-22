<?php

namespace App\Entity;

use ApiPlatform\Doctrine\Orm\Filter\BooleanFilter;
use ApiPlatform\Metadata\ApiFilter;
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use App\ApiResource\UserBanInput;
use App\Repository\UserRepository;
use App\State\UserBanProcessor;
use App\State\UserDeletionProcessor;
use App\State\UserListProvider;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Un usuario no tiene ninguna salida pública: no hay alias, y el recurso solo lo
 * lee un admin (o el propio interesado). email y password nunca llevan
 * #[Groups], y el normalizationContext explícito impide que API Platform
 * exponga nada fuera de ese grupo.
 */
#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'app_user')]
#[UniqueEntity('email')]
#[ApiFilter(BooleanFilter::class, properties: ['isBanned', 'isVerified'])]
#[ApiResource(
    operations: [
        // El censo de usuarios es material de admin: lo justo para poder
        // suspender una cuenta (id, universidad, estado y número de reseñas).
        new Get(security: "is_granted('ROLE_ADMIN') or object === user", provider: UserListProvider::class),
        new GetCollection(security: "is_granted('ROLE_ADMIN')", order: ['id' => 'DESC'], provider: UserListProvider::class),
        // Sprint 5, I5.1: ban/unban restringido a ROLE_ADMIN. No es un PUT
        // de User a propósito (mismo motivo que ReviewModerationInput): un
        // input mínimo con solo `action`, sin abrir el resto de campos del
        // usuario a edición admin.
        // Baja de la propia cuenta. Solo el interesado: un admin que quiera
        // apartar a alguien tiene el baneo, que es reversible y auditado.
        new Delete(
            security: "is_granted('ROLE_USER') and object === user",
            processor: UserDeletionProcessor::class,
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
    #[Groups(['user:read'])]
    private Uuid $id;

    // Email: SOLO uso interno de auth. Nunca en un grupo de salida.
    #[ORM\Column(length: 180, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Email]
    private string $email = '';

    // Se fija en el alta a partir del dominio del correo (UniversityDomain).
    #[ORM\ManyToOne(targetEntity: University::class)]
    #[ORM\JoinColumn(name: 'university_id', nullable: true, onDelete: 'NO ACTION')]
    #[Groups(['user:read'])]
    #[ApiProperty(writable: false)]
    private ?University $university = null;

    #[ORM\Column]
    private string $password = '';

    /** @var list<string> */
    #[ORM\Column(type: 'json')]
    private array $roles = ['ROLE_USER'];

    #[ORM\Column]
    private bool $isVerified = false;

    #[ORM\Column]
    private bool $isBanned = false;

    // Sin columna: lo rellena UserListProvider para la vista de administración.
    #[Groups(['user:read'])]
    #[ApiProperty(writable: false)]
    private ?int $reviewCount = null;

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

    // Recuperación de contraseña (mismo patrón que la verificación de email:
    // token de un solo uso con caducidad, comparado con hash_equals).
    #[ORM\Column(name: 'password_reset_token', length: 64, unique: true, nullable: true)]
    private ?string $passwordResetToken = null;

    #[ORM\Column(name: 'password_reset_token_expires_at', nullable: true)]
    private ?\DateTimeImmutable $passwordResetTokenExpiresAt = null;

    // Baja de la propia cuenta. La fila no se borra: reviews, comentarios y
    // denuncias la referencian con FK NO ACTION, y borrarla en cascada se
    // llevaría por delante el histórico de moderación. Lo que desaparece es
    // el dato personal (ver anonymize()).
    #[ORM\Column(name: 'deleted_at', nullable: true)]
    #[ApiProperty(writable: false)]
    private ?\DateTimeImmutable $deletedAt = null;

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
        $this->email = self::normalizeEmail($email);

        return $this;
    }

    /**
     * Un buzón es una sola cuenta: sin esto, Ana@uni.es y ana@uni.es serían dos,
     * con dos reseñas de la misma asignatura.
     */
    public static function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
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

    public function getReviewCount(): ?int
    {
        return $this->reviewCount;
    }

    public function setReviewCount(int $reviewCount): static
    {
        $this->reviewCount = $reviewCount;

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

    #[Groups(['user:read'])]
    #[SerializedName('isVerified')]
    public function isVerified(): bool
    {
        return $this->isVerified;
    }

    public function setVerified(bool $isVerified): static
    {
        $this->isVerified = $isVerified;

        return $this;
    }

    #[Groups(['user:read'])]
    #[SerializedName('isBanned')]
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

    /**
     * Token de recuperación de un solo uso, válido 1 hora — bastante más
     * corto que el de verificación de alta: quien lo pide está delante del
     * navegador ahora mismo, y un enlace que abre la puerta a una cuenta no
     * debería quedarse vivo un día entero en un buzón.
     */
    public function issuePasswordResetToken(): string
    {
        $token = bin2hex(random_bytes(32));
        $this->passwordResetToken = $token;
        $this->passwordResetTokenExpiresAt = new \DateTimeImmutable('+1 hour');

        return $token;
    }

    public function isPasswordResetTokenValid(string $token): bool
    {
        if (null === $this->passwordResetToken || null === $this->passwordResetTokenExpiresAt) {
            return false;
        }

        if ($this->passwordResetTokenExpiresAt < new \DateTimeImmutable()) {
            return false;
        }

        return hash_equals($this->passwordResetToken, $token);
    }

    public function clearPasswordResetToken(): static
    {
        $this->passwordResetToken = null;
        $this->passwordResetTokenExpiresAt = null;

        return $this;
    }

    public function isDeleted(): bool
    {
        return null !== $this->deletedAt;
    }

    public function getDeletedAt(): ?\DateTimeImmutable
    {
        return $this->deletedAt;
    }

    /**
     * Baja de cuenta: sustituye los datos personales por valores sin
     * significado y deja la contraseña inutilizable.
     *
     * El email se reemplaza en vez de vaciarse porque es la columna de
     * identificación del provider de seguridad y tiene UNIQUE: dejarlo vacío
     * chocaría a la segunda baja. Lleva el id entero: los primeros caracteres
     * de un UUID v7 son la hora, y dos cuentas creadas en el mismo minuto
     * chocaban al darse de baja.
     */
    public function anonymize(): static
    {
        $this->email = sprintf('cuenta-eliminada+%s@invalid', $this->id);
        $this->university = null;
        $this->password = '';
        $this->roles = ['ROLE_USER'];
        $this->deletedAt = new \DateTimeImmutable();

        return $this->clearVerificationToken()->clearPasswordResetToken();
    }
}
