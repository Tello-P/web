<?php

namespace App\State;

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\Pagination\Pagination;
use ApiPlatform\State\Pagination\TraversablePaginator;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\PublicReviewOutput;
use App\Entity\User;
use App\Repository\ReviewRepository;
use App\Service\ReviewOutputMapper;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Uid\Uuid;

/**
 * Lectura pública de reseñas: solo las de ReviewRepository::publicQueryBuilder y
 * solo por publicId. Un id interno da el mismo 404 que uno inventado.
 *
 * @implements ProviderInterface<PublicReviewOutput>
 */
final class PublicReviewProvider implements ProviderInterface
{
    public function __construct(
        private readonly ReviewRepository $reviews,
        private readonly ReviewOutputMapper $mapper,
        private readonly Pagination $pagination,
        private readonly Security $security,
    ) {
    }

    /**
     * @param array<string, mixed> $uriVariables
     * @param array<string, mixed> $context
     *
     * @return PublicReviewOutput|TraversablePaginator<PublicReviewOutput>|null
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): PublicReviewOutput|TraversablePaginator|null
    {
        $user = $this->security->getUser();
        $reader = $user instanceof User ? $user : null;

        if (!$operation instanceof CollectionOperationInterface) {
            $publicId = self::uuid($uriVariables['publicId'] ?? null);
            $review = null !== $publicId ? $this->reviews->findPublicByPublicId($publicId) : null;

            return null !== $review ? $this->mapper->mapManyPublic([$review], $reader)[0] : null;
        }

        $request = $context['request'] ?? null;
        $query = $request instanceof Request ? $request->query->all() : [];
        $professor = self::filter($query, 'professor');
        $professorSubject = self::filter($query, 'professorSubject');
        if (null === $professor && null === $professorSubject) {
            throw new BadRequestHttpException('Indica un docente (?professor={id}) o una de sus asignaturas (?professorSubject={id}).');
        }

        [$page, $offset, $limit] = $this->pagination->getPagination($operation, $context);
        [$reviews, $total] = $this->reviews->findPublicPage($professor, $professorSubject, $limit, $offset, 'recent' === ($query['sort'] ?? null));

        return new TraversablePaginator(new \ArrayIterator($this->mapper->mapManyPublic($reviews, $reader)), $page, $limit, $total);
    }

    /**
     * @param array<string, mixed> $query
     */
    private static function filter(array $query, string $name): ?Uuid
    {
        if (!isset($query[$name])) {
            return null;
        }

        return self::uuid($query[$name]) ?? throw new BadRequestHttpException(sprintf('El filtro "%s" no es un identificador válido.', $name));
    }

    private static function uuid(mixed $value): ?Uuid
    {
        return match (true) {
            $value instanceof Uuid => $value,
            \is_string($value) && Uuid::isValid($value) => Uuid::fromString($value),
            default => null,
        };
    }
}
