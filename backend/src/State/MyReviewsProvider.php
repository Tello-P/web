<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\ReviewOutput;
use App\Entity\User;
use App\Repository\ReviewRepository;
use App\Service\ReviewOutputMapper;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * GET /me/reviews: las reseñas propias, también las ocultas por moderación.
 *
 * @implements ProviderInterface<ReviewOutput>
 */
final class MyReviewsProvider implements ProviderInterface
{
    public function __construct(
        private readonly ReviewRepository $reviews,
        private readonly ReviewOutputMapper $mapper,
        private readonly Security $security,
    ) {
    }

    /**
     * @return list<ReviewOutput>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $user = $this->security->getUser();

        // El firewall ya exige sesión; esto cubre que el provider corra antes que
        // la comprobación de security de la operación.
        return $user instanceof User ? $this->mapper->mapMany($this->reviews->findByAuthor($user)) : [];
    }
}
