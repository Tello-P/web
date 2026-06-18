<?php

namespace App\State;

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\ReviewOutput;
use App\Entity\Review;
use App\Repository\ReviewRepository;
use Symfony\Component\Uid\Uuid;

/**
 * @implements ProviderInterface<ReviewOutput>
 */
final class ReviewOutputProvider implements ProviderInterface
{
    public function __construct(private readonly ReviewRepository $reviews)
    {
    }

    /**
     * @param array<string, mixed> $uriVariables
     * @param array<string, mixed> $context
     *
     * @return ReviewOutput|list<ReviewOutput>|null
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ReviewOutput|array|null
    {
        if ($operation instanceof CollectionOperationInterface) {
            return array_map(self::map(...), $this->reviews->findAll());
        }

        $id = $uriVariables['id'] ?? null;
        $uuid = match (true) {
            $id instanceof Uuid => $id,
            \is_string($id) && Uuid::isValid($id) => Uuid::fromString($id),
            default => null,
        };

        if (null === $uuid) {
            return null;
        }

        $review = $this->reviews->find($uuid);

        return null !== $review ? self::map($review) : null;
    }

    /**
     * Pública: la reutilizan ReviewProcessor/ReviewDeleteProcessor (Sprint 3)
     * para devolver el mismo contrato de salida desde las operaciones de
     * escritura sin duplicar el mapeo.
     */
    public static function map(Review $review): ReviewOutput
    {
        $output = new ReviewOutput();
        $output->id = (string) $review->getId();
        $output->username = $review->getUser()->getUsername();
        $output->scoreGlobal = $review->getScoreGlobal();
        $output->scoreEase = $review->getScoreEase();
        $output->scoreLearning = $review->getScoreLearning();
        $output->description = $review->getDescription();
        $output->tips = $review->getTips();
        $output->date = $review->getCreatedAt()->format('Y-m-d');

        return $output;
    }
}
