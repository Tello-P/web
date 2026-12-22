<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Review;
use App\Repository\ReviewRepository;
use App\Service\ReviewAggregate;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Uid\Uuid;

/**
 * Delete de Review (Sprint 3, I3.1/I3.2/I3.3): soft-delete (deleted_at) en
 * vez de EntityManager::remove(), y resta la review del agregado de
 * su ProfessorSubject en el mismo flush().
 *
 * @implements ProcessorInterface<mixed, null>
 */
final class ReviewDeleteProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ReviewRepository $reviews,
        private readonly ReviewAggregate $aggregate,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ?Review
    {
        $id = $uriVariables['id'] ?? null;
        $uuid = $id instanceof Uuid ? $id : (\is_string($id) && Uuid::isValid($id) ? Uuid::fromString($id) : null);
        $review = null !== $uuid ? $this->reviews->find($uuid) : null;

        // Mismo guard explícito que ReviewProcessor::loadEditable: borrar dos
        // veces no debe restar el agregado dos veces.
        if (null === $review || null !== $review->getDeletedAt()) {
            throw new NotFoundHttpException();
        }

        // La condición de "esto contaba en la media" vive en ReviewAggregate,
        // no repetida aquí: si un admin ya la ocultó, o el baneo de su autor
        // ya la excluyó, restarla otra vez descuadraría el agregado.
        $this->aggregate->removeIfCounted($review);
        $review->setDeletedAt(new \DateTime());

        $this->entityManager->flush();

        return null;
    }
}
