<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\ReviewLikeStatus;
use App\Entity\ReviewLike;
use App\Entity\User;
use App\Repository\ReviewLikeRepository;
use App\Repository\ReviewRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Uid\Uuid;

/**
 * POST /api/reviews/{publicId}/like (Sprint 3, I3.4): toggle idempotente, nunca un
 * 409 — la segunda llamada del mismo usuario quita el like en vez de
 * rechazarlo. El constraint único [review_id, user_id] sigue siendo la
 * barrera dura contra duplicados; el catch de abajo solo absorbe la carrera
 * entre dos toggles simultáneos del mismo usuario, devolviendo el mismo
 * resultado (liked: true) que si no hubiera habido carrera.
 *
 * @implements ProcessorInterface<mixed, ReviewLikeStatus>
 */
final class ReviewLikeToggleProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ReviewRepository $reviews,
        private readonly ReviewLikeRepository $likes,
        private readonly Security $security,
        private readonly RateLimiterFactory $reviewLikeLimiter,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ReviewLikeStatus
    {
        $user = $this->security->getUser();
        \assert($user instanceof User);

        if (!$this->reviewLikeLimiter->create((string) $user->getId())->consume(1)->isAccepted()) {
            throw new TooManyRequestsHttpException(null, 'Has marcado muchas reseñas en poco tiempo. Inténtalo más tarde.');
        }

        // Solo sobre reseñas que el público puede ver: responder otra cosa que 404
        // a las demás confirmaría que existen.
        $publicId = $uriVariables['publicId'] ?? null;
        $uuid = $publicId instanceof Uuid ? $publicId : (\is_string($publicId) && Uuid::isValid($publicId) ? Uuid::fromString($publicId) : null);
        $review = null !== $uuid ? $this->reviews->findPublicByPublicId($uuid) : null;

        if (null === $review) {
            throw new NotFoundHttpException();
        }

        if ($review->getUser() === $user) {
            throw new AccessDeniedHttpException('No puedes marcar como útil tu propia reseña.');
        }

        $existing = $this->likes->findOneForPair($review, $user);

        $output = new ReviewLikeStatus();

        if (null !== $existing) {
            $this->entityManager->remove($existing);
            $this->entityManager->flush();
            $output->liked = false;

            return $output;
        }

        $like = new ReviewLike();
        $like->setReview($review)->setUser($user);
        $this->entityManager->persist($like);

        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException) {
            // Carrera entre dos toggles del mismo usuario: ya está dado, el
            // resultado para el cliente es el mismo que si hubiera llegado
            // primero (idempotente, nunca un 409 aquí).
        }

        $output->liked = true;

        return $output;
    }
}
