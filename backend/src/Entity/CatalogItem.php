<?php

namespace App\Entity;

use App\Enum\CatalogStatus;
use Symfony\Component\Uid\Uuid;

/**
 * Elemento del catálogo que un usuario puede proponer y un admin aprueba:
 * Degree, Subject y ProfessorSubject. Professor tiene su propio circuito.
 */
interface CatalogItem
{
    public function getId(): Uuid;

    public function getStatus(): CatalogStatus;

    public function setStatus(CatalogStatus $status): static;

    public function getCreatedBy(): ?User;

    public function setCreatedBy(?User $createdBy): static;
}
