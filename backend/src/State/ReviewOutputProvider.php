<?php

namespace App\State;

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\ReviewOutput;
use App\Entity\Review;
use App\Entity\ReviewTag;
use App\Repository\ReviewRepository;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Uid\Uuid;

/**
 * GET de Review: usa findAllVisible()/findVisibleById() (Sprint 4, I4.4),
 * no findAll()/find() — una Review solo es pública si además su Professor
 * está Published (visibilidad encadenada, calculada en lectura, sin
 * cascada de escritura al moderar el Professor). Sigue siendo un array PHP
 * plano envuelto en array_map, igual que desde Sprint 3: nunca ha pasado
 * por el Paginator/COUNT automático de Doctrine de API Platform, así que
 * añadir el JOIN no introduce el riesgo clásico de "COUNT incorrecto con
 * JOIN a una colección" — ese mecanismo nunca estuvo en juego aquí.
 *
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
            /** @var Request|null $request */
            $request = $context['request'] ?? null;
            $professorId = $request?->query->get('professor');

            if (\is_string($professorId) && Uuid::isValid($professorId)) {
                return array_map(self::map(...), $this->reviews->findAllVisibleByProfessor(Uuid::fromString($professorId)));
            }

            return array_map(self::map(...), $this->reviews->findAllVisible());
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

        $review = $this->reviews->findVisibleById($uuid);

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
        $output->tags = array_values(array_map(static fn (ReviewTag $tag): string => $tag->getName(), $review->getTags()->toArray()));

        return $output;
    }
}
