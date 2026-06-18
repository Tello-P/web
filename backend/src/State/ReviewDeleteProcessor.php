<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Review;
use App\Enum\ReviewStatus;
use App\Repository\ReviewRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Uid\Uuid;

/**
 * Delete de Review (Sprint 3, I3.1/I3.2/I3.3): soft-delete (deleted_at) en
 * vez de EntityManager::remove(), y resta la review del agregado del
 * Professor en el mismo flush().
 *
 * @implements ProcessorInterface<mixed, null>
 */
final class ReviewDeleteProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ReviewRepository $reviews,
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

        // Sprint 4 (I4.2): si un admin ya ocultó esta Review, su score ya se
        // restó del agregado en ese momento. Si el autor la borra después,
        // no hay que restarlo otra vez — solo las Review que siguen
        // Published de verdad cuentan en el agregado.
        if (ReviewStatus::Published === $review->getStatus()) {
            $review->getProfessorSubject()->getProfessor()->removeReviewScore($review->getScoreGlobal());
        }
        $review->setDeletedAt(new \DateTime());

        $this->entityManager->flush();

        return null;
    }
}
