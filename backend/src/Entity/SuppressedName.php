<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/**
 * Huella (HMAC) de un docente suprimido, para que no se vuelva a proponer. No
 * guarda el nombre ni a quién correspondía: ver App\Service\SuppressedNames.
 */
#[ORM\Entity]
#[ORM\Table(name: 'suppressed_name')]
class SuppressedName
{
    #[ORM\Id, ORM\Column(type: 'uuid', unique: true)]
    #[ORM\GeneratedValue(strategy: 'NONE')]
    private Uuid $id;

    #[ORM\Column(length: 64, unique: true)]
    private string $fingerprint;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(string $fingerprint)
    {
        $this->id = Uuid::v7();
        $this->fingerprint = $fingerprint;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getFingerprint(): string
    {
        return $this->fingerprint;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
