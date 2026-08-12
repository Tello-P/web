<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\ReviewCommentInput;
use App\Entity\ReviewComment;
use App\Entity\User;
use App\Repository\ReviewCommentRepository;
use App\Repository\ReviewRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Uid\Uuid;

/**
 * Post y Put de ReviewComment (Sprint 3, I3.4). Ambos usan ReviewCommentInput
 * a propósito, incluso Put (que ignora $input->review): el processor
 * "estándar" de API Platform para Put (PersistProcessor) lee por reflexión
 * TODAS las propiedades del objeto deserializado, incluidas las
 * ApiProperty(writable: false) — y como ReviewComment::$review/$user son
 * propiedades tipadas sin valor por defecto, esa lectura revienta con
 * "must not be accessed before initialization" en cuanto el body no las
 * trae. Usar nuestro propio processor para Put evita ese camino entero: solo
 * tocamos $data->content, nunca $data->review/$user.
 *
 * El autor se toma siempre del token autenticado, nunca del body.
 *
 * @implements ProcessorInterface<ReviewCommentInput, ReviewComment>
 */
final class ReviewCommentProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ReviewRepository $reviews,
        private readonly ReviewCommentRepository $comments,
        private readonly Security $security,
        private readonly RateLimiterFactory $commentCreateLimiter,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ReviewComment
    {
        $user = $this->security->getUser();
        \assert($user instanceof User);

        $id = $uriVariables['id'] ?? null;
        if (null !== $id) {
            return $this->update($id, $data);
        }

        return $this->create($data, $user);
    }

    private function update(string|Uuid $id, ReviewCommentInput $input): ReviewComment
    {
        $uuid = $id instanceof Uuid ? $id : (Uuid::isValid($id) ? Uuid::fromString($id) : null);
        $comment = null !== $uuid ? $this->comments->find($uuid) : null;

        if (null === $comment) {
            throw new NotFoundHttpException();
        }

        $comment->setContent($input->content);
        $this->entityManager->flush();

        return $comment;
    }

    private function create(ReviewCommentInput $input, User $user): ReviewComment
    {
        // Los comentarios eran la única escritura pública sin límite de
        // frecuencia: reseñas, denuncias y solicitudes ya lo tenían.
        $limiter = $this->commentCreateLimiter->create((string) $user->getId());
        if (!$limiter->consume(1)->isAccepted()) {
            throw new TooManyRequestsHttpException(null, 'Demasiados comentarios en poco tiempo. Inténtalo más tarde.');
        }

        // $input->review es la IRI en bruto (ver ReviewCommentInput): se
        // extrae el id a mano en vez de depender de la resolución automática
        // de IRI a objeto, que para Review falla (su Get usa ReviewOutput,
        // no la entidad, vía ReviewOutputProvider).
        $id = basename($input->review);
        $uuid = Uuid::isValid($id) ? Uuid::fromString($id) : null;
        $review = null !== $uuid ? $this->reviews->find($uuid) : null;

        if (null === $review) {
            throw new NotFoundHttpException('Review no encontrada.');
        }

        $comment = new ReviewComment();
        $comment->setReview($review)->setUser($user)->setContent($input->content);

        $this->entityManager->persist($comment);
        $this->entityManager->flush();

        return $comment;
    }
}
