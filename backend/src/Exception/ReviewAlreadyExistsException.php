<?php

namespace App\Exception;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ErrorResource;
use ApiPlatform\Metadata\Exception\ProblemExceptionInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Uid\Uuid;

/** 409 al reseñar otra vez lo mismo, con el id de la reseña que ya existe para poder abrirla. */
#[ErrorResource(status: 409, openapi: false)]
final class ReviewAlreadyExistsException extends ConflictHttpException implements ProblemExceptionInterface
{
    public function __construct(private readonly Uuid $reviewId)
    {
        parent::__construct('Ya has reseñado a este docente en esta asignatura. Puedes cambiar tu reseña en "Mis reseñas".');
    }

    #[Groups(['jsonld', 'jsonproblem'])]
    #[ApiProperty(writable: false)]
    public function getReviewId(): string
    {
        return (string) $this->reviewId;
    }

    #[Groups(['jsonld', 'jsonproblem'])]
    public function getType(): string
    {
        return '/errors/review-already-exists';
    }

    #[Groups(['jsonld', 'jsonproblem'])]
    public function getTitle(): string
    {
        return 'Reseña ya existente';
    }

    #[Groups(['jsonld', 'jsonproblem'])]
    public function getStatus(): int
    {
        return $this->getStatusCode();
    }

    #[Groups(['jsonld', 'jsonproblem'])]
    public function getDetail(): string
    {
        return $this->getMessage();
    }

    #[Groups(['jsonld', 'jsonproblem'])]
    public function getInstance(): ?string
    {
        return null;
    }
}
