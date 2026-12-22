<?php

namespace App\State;

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Entity\User;
use App\Repository\UserRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Usuarios para administración: la lectura estándar de Doctrine más el número
 * de reseñas de cada uno, en una sola consulta por página.
 *
 * @implements ProviderInterface<User>
 */
final class UserListProvider implements ProviderInterface
{
    /**
     * @param ProviderInterface<User> $itemProvider
     * @param ProviderInterface<User> $collectionProvider
     */
    public function __construct(
        #[Autowire(service: 'api_platform.doctrine.orm.state.item_provider')]
        private readonly ProviderInterface $itemProvider,
        #[Autowire(service: 'api_platform.doctrine.orm.state.collection_provider')]
        private readonly ProviderInterface $collectionProvider,
        private readonly UserRepository $users,
    ) {
    }

    /**
     * @return iterable<User>|User|null
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): iterable|object|null
    {
        if ($operation instanceof CollectionOperationInterface) {
            /** @var iterable<User> $users */
            $users = $this->collectionProvider->provide($operation, $uriVariables, $context);
            $this->countReviews([...$users]);

            return $users;
        }

        $user = $this->itemProvider->provide($operation, $uriVariables, $context);
        if (!$user instanceof User) {
            return null;
        }

        $this->countReviews([$user]);

        return $user;
    }

    /**
     * @param array<User> $users
     */
    private function countReviews(array $users): void
    {
        $counts = $this->users->reviewCounts(array_map(static fn (User $u): string => (string) $u->getId(), array_values($users)));

        foreach ($users as $user) {
            $user->setReviewCount($counts[(string) $user->getId()] ?? 0);
        }
    }
}
