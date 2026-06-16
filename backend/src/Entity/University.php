<?php

namespace App\Entity;

use App\Repository\UniversityRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

// PARCIAL (creada en I1.2): solo lleva los campos que necesita
// UniversityEmailValidator. Sprint 2 (I2.1) completa acronym, CRUD admin-only
// vía ApiResource y la relación con Degree.
#[ORM\Entity(repositoryClass: UniversityRepository::class)]
#[ORM\Table(name: 'university')]
class University
{
    #[ORM\Id, ORM\Column(type: 'uuid', unique: true)]
    #[ORM\GeneratedValue(strategy: 'NONE')]
    private Uuid $id;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    private string $name = '';

    #[ORM\Column(name: 'email_domain', length: 255, unique: true)]
    #[Assert\NotBlank]
    private string $emailDomain = '';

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

    public function getEmailDomain(): string
    {
        return $this->emailDomain;
    }

    public function setEmailDomain(string $emailDomain): static
    {
        $this->emailDomain = $emailDomain;

        return $this;
    }
}
