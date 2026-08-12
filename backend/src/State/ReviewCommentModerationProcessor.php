<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\ReviewCommentModerationInput;
use App\Entity\ReviewComment;
use App\Enum\ReviewStatus;
use App\Repository\ReviewCommentRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Uid\Uuid;

/**
 * POST /review_comments/{id}/moderate: hide/restore para ROLE_ADMIN, con las
 * mismas transiciones que ReviewModerationProcessor.
 *
 * Antes de esto, la única herramienta del admin sobre un comentario era el
 * borrado duro (DELETE), que además no dejaba rastro. Un comentario denunciado
 * y retirado tiene que poder revisarse y devolverse si la denuncia era falsa.
 *
 * @implements ProcessorInterface<ReviewCommentModerationInput, ReviewComment>
 */
final class ReviewCommentModerationProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ReviewCommentRepository $comments,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ReviewComment
    {
        $id = $uriVariables['id'] ?? null;
        $uuid = $id instanceof Uuid ? $id : (\is_string($id) && Uuid::isValid($id) ? Uuid::fromString($id) : null);
        $comment = null !== $uuid ? $this->comments->find($uuid) : null;

        if (null === $comment) {
            throw new NotFoundHttpException();
        }

        match ($data->action) {
            'hide' => $this->hide($comment),
            'restore' => $this->restore($comment),
            default => throw new ConflictHttpException('Acción de moderación desconocida.'),
        };

        $this->entityManager->flush();

        return $comment;
    }

    private function hide(ReviewComment $comment): void
    {
        if (ReviewStatus::Published !== $comment->getStatus()) {
            throw new ConflictHttpException('Solo se puede ocultar un comentario publicado.');
        }

        $comment->hide();
    }

    private function restore(ReviewComment $comment): void
    {
        if (ReviewStatus::Hidden !== $comment->getStatus()) {
            throw new ConflictHttpException('Solo se puede restaurar un comentario oculto.');
        }

        $comment->restore();
    }
}
