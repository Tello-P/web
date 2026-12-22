<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\ReviewOutput;
use App\Repository\ReviewRepository;
use App\Service\ReviewOutputMapper;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Uid\Uuid;

/**
 * GET /admin/reviews?professor={id}: todas las reseñas de un docente, con su
 * autor (id, nunca el correo), para moderarlas.
 *
 * @implements ProviderInterface<ReviewOutput>
 */
final class AdminReviewsProvider implements ProviderInterface
{
    public function __construct(
        private readonly ReviewRepository $reviews,
        private readonly ReviewOutputMapper $mapper,
        private readonly Security $security,
    ) {
    }

    /**
     * @param array<string, mixed> $context
     *
     * @return list<ReviewOutput>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        // API Platform puede leer antes de comprobar security: sin esto, un
        // usuario normal vería un 400 en vez de un 403.
        if (!$this->security->isGranted('ROLE_ADMIN')) {
            return [];
        }

        $request = $context['request'] ?? null;
        $professor = $request instanceof Request ? $request->query->all()['professor'] ?? null : null;
        if (!\is_string($professor) || !Uuid::isValid($professor)) {
            throw new BadRequestHttpException('Indica un docente: ?professor={id}.');
        }

        return $this->mapper->mapManyWithAuthor($this->reviews->findByProfessor(Uuid::fromString($professor)));
    }
}
