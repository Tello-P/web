<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\UserBanInput;
use App\Entity\User;
use App\Repository\ReviewRepository;
use App\Repository\UserRepository;
use App\Service\ReviewAggregate;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Uid\Uuid;

/**
 * POST /users/{id}/ban (Sprint 5, I5.1): ban/unban restringido a
 * ROLE_ADMIN. Auditoría (bannedBy/bannedAt) vía User::ban()/unban().
 *
 * Consistencia con el agregado (ver comentario en Review::$excludedFromAggregate):
 * no hay un subscriber de Doctrine reutilizable para esto — los agregados de
 * ProfessorSubject se ajustan con llamadas explícitas a addReviewScore/
 * removeReviewScore desde los write processors de Review (Sprint 3, I3.2/
 * I3.3; confirmado en la auditoría de Tarea 0 del plan de Sprint 5), nunca
 * un listener Doctrine. Banear/desbanear hace exactamente lo mismo a mano,
 * para N reviews del usuario en vez de 1.
 *
 * @implements ProcessorInterface<UserBanInput, User>
 */
final class UserBanProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserRepository $users,
        private readonly ReviewRepository $reviews,
        private readonly Security $security,
        private readonly ReviewAggregate $aggregate,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): User
    {
        $id = $uriVariables['id'] ?? null;
        $uuid = $id instanceof Uuid ? $id : (\is_string($id) && Uuid::isValid($id) ? Uuid::fromString($id) : null);
        $user = null !== $uuid ? $this->users->find($uuid) : null;

        if (null === $user) {
            throw new NotFoundHttpException();
        }

        match ($data->action) {
            'ban' => $this->ban($user),
            'unban' => $this->unban($user),
            default => throw new ConflictHttpException(sprintf('Acción de baneo desconocida: "%s".', $data->action)),
        };

        $this->entityManager->flush();

        return $user;
    }

    private function ban(User $user): void
    {
        if ($user->isBanned()) {
            throw new ConflictHttpException('El usuario ya está baneado.');
        }

        // Tampoco a uno mismo: dejaría la web sin nadie que pudiera deshacerlo.
        if (\in_array('ROLE_ADMIN', $user->getRoles(), true)) {
            throw new ConflictHttpException('No se puede suspender una cuenta de administración.');
        }

        $admin = $this->security->getUser();
        \assert($admin instanceof User); // security: is_granted('ROLE_ADMIN') ya lo garantiza
        $user->ban($admin);

        // También las que ya estaban ocultas: si se excluyeran solo las
        // publicadas, restaurar una durante la suspensión la devolvería a la media.
        foreach ($this->reviews->findNotExcludedByUser($user) as $review) {
            $this->aggregate->removeIfCounted($review);
            $review->setExcludedFromAggregate(true);
        }
    }

    private function unban(User $user): void
    {
        if (!$user->isBanned()) {
            throw new ConflictHttpException('El usuario no está baneado.');
        }

        $user->unban();

        foreach ($this->reviews->findExcludedByUserBan($user) as $review) {
            // addIfCounts, no una suma incondicional: si mientras el usuario
            // estaba baneado un admin ocultó una de sus reseñas, o el propio
            // usuario la borró, desbanear no debe devolverla a la media.
            $review->setExcludedFromAggregate(false);
            $this->aggregate->addIfCounts($review);
        }
    }
}
