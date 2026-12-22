<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\CatalogModerationInput;
use App\Entity\CatalogItem;
use App\Entity\User;
use App\Service\CatalogModerator;
use App\Service\Notifier;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Uid\Uuid;

/**
 * POST /{degrees|subjects|professor_subjects}/{id}/moderate.
 *
 * @implements ProcessorInterface<CatalogModerationInput, CatalogItem>
 */
final class CatalogModerationProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly CatalogModerator $moderator,
        private readonly Security $security,
        private readonly Notifier $notifier,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): CatalogItem
    {
        $id = $uriVariables['id'] ?? null;
        $uuid = $id instanceof Uuid ? $id : (\is_string($id) && Uuid::isValid($id) ? Uuid::fromString($id) : null);
        /** @var class-string $class */
        $class = $operation->getClass();
        $item = null !== $uuid ? $this->entityManager->find($class, $uuid) : null;

        if (!$item instanceof CatalogItem) {
            throw new NotFoundHttpException();
        }

        $admin = $this->security->getUser();
        \assert($admin instanceof User);

        'approve' === $data->action
            ? $this->moderator->approve($item)
            : $this->moderator->reject($item, $admin);

        $this->entityManager->flush();
        $this->notifier->send();

        return $item;
    }
}
