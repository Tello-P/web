<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\ReviewInput;
use App\ApiResource\ReviewOutput;
use App\Entity\Review;
use App\Entity\User;
use App\Repository\ReviewRepository;
use App\Repository\ReviewTagRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Uid\Uuid;

/**
 * Maneja Post y Put de Review (Sprint 3, I3.2): la regla de los 30 días y la
 * actualización de los agregados de Professor viven aquí, no en un listener
 * Doctrine — ver razonamiento en el plan de Sprint 3 (Professor::
 * addReviewScore/applyReviewScoreDelta se llaman dentro del mismo flush()
 * que persiste la Review, comparten transacción).
 *
 * @implements ProcessorInterface<ReviewInput, ReviewOutput>
 */
final class ReviewProcessor implements ProcessorInterface
{
    private const COOLDOWN_DAYS = 30;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ReviewRepository $reviews,
        private readonly ReviewTagRepository $reviewTags,
        private readonly Security $security,
        private readonly RateLimiterFactory $reviewCreateLimiter,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ReviewOutput
    {
        $user = $this->security->getUser();
        \assert($user instanceof User); // security: is_granted('ROLE_USER') / EDIT ya lo garantiza

        $id = $uriVariables['id'] ?? null;

        if (null !== $id) {
            // Put: edición directa por id, sin cooldown — es la vía a la que
            // apunta el mensaje 409 del path de creación bloqueada.
            return $this->update($this->loadEditable($id), $data);
        }

        return $this->createOrCooldown($data, $user);
    }

    private function loadEditable(string|Uuid $id): Review
    {
        $uuid = $id instanceof Uuid ? $id : (Uuid::isValid($id) ? Uuid::fromString($id) : null);
        $review = null !== $uuid ? $this->reviews->find($uuid) : null;

        // No fiarse solo del SoftDeleteFilter: se comprueba explícitamente
        // para que el guard valga independientemente de qué provider haya
        // cargado (o no) el recurso antes de llegar aquí. Sin esto, editar
        // una reseña ya borrada por su propio autor (ReviewVoter::EDIT sigue
        // autorizando, sigue siendo suya) volvería a aplicar un delta sobre
        // un agregado del que ya se restó.
        if (null === $review || null !== $review->getDeletedAt()) {
            throw new NotFoundHttpException();
        }

        return $review;
    }

    /**
     * Resuelve y valida los tags ANTES de cualquier otra cosa (Sprint 5,
     * I5.3): es la comprobación más barata (una sola query, sin tocar
     * ProfessorSubject ni el cooldown de 30 días), así que un id de tag
     * inválido/desactivado aborta con 422 sin haber rozado todavía el
     * agregado de Professor ni el estado de la Review — nunca a medias.
     *
     * @param list<string> $ids
     *
     * @return list<\App\Entity\ReviewTag>
     */
    private function resolveTags(array $ids): array
    {
        $uuids = array_map(
            static fn (string $id) => Uuid::isValid($id) ? Uuid::fromString($id) : throw new UnprocessableEntityHttpException('Tag de reseña no válido.'),
            $ids,
        );

        $tags = $this->reviewTags->findActiveByIds($uuids);

        if (\count($tags) !== \count(array_unique($ids))) {
            throw new UnprocessableEntityHttpException('Uno o más tags no existen o no están activos en el catálogo.');
        }

        return $tags;
    }

    private function createOrCooldown(ReviewInput $input, User $user): ReviewOutput
    {
        // Sprint 6 (I6.3): solo en la vía de creación (POST), no en update()
        // — el cooldown de 30 días ya limita la frecuencia de ediciones de
        // una misma reseña, esto protege contra muchas reseñas nuevas
        // distintas en poco tiempo. Clave por usuario (ya autenticado),
        // no por IP, igual que el cooldown.
        $limiter = $this->reviewCreateLimiter->create((string) $user->getId());
        if (!$limiter->consume(1)->isAccepted()) {
            throw new TooManyRequestsHttpException(null, 'Demasiadas reseñas creadas en poco tiempo. Inténtalo más tarde.');
        }

        $tags = $this->resolveTags($input->tags);

        $professorSubject = $input->professorSubject;
        \assert(null !== $professorSubject); // Assert\NotNull en ReviewInput ya lo garantiza tras la validación

        $existing = $this->reviews->findOneForPair($user, $professorSubject);

        if (null !== $existing) {
            $daysSinceUpdate = $existing->getUpdatedAt()->diff(new \DateTime())->days;
            if ($daysSinceUpdate < self::COOLDOWN_DAYS) {
                throw new ConflictHttpException(sprintf('Ya reseñaste a este profesor en esta asignatura. Edita la reseña existente (PUT /api/reviews/%s). Podrás reemplazarla en %d día(s).', $existing->getId(), self::COOLDOWN_DAYS - $daysSinceUpdate));
            }

            return $this->update($existing, $input);
        }

        $review = new Review();
        $review->setUser($user)->setProfessorSubject($professorSubject);
        $this->applyInput($review, $input);
        $review->setTags($tags);

        $professorSubject->getProfessor()->addReviewScore($input->scoreGlobal);

        $this->entityManager->persist($review);

        try {
            // Un solo flush() para la Review nueva y el ajuste del Professor:
            // si la inserción colisiona (carrera con otra petición), nada de
            // esto llega a la base de datos — no hay un flush previo del
            // Professor que pueda quedar persistido por su cuenta.
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException) {
            throw new ConflictHttpException('Reseña ya existente, recarga e inténtalo de nuevo.');
        }

        return ReviewOutputProvider::map($review);
    }

    private function update(Review $review, ReviewInput $input): ReviewOutput
    {
        // Tags se resuelven aquí también (no solo en createOrCooldown): este
        // método es el único punto de entrada tanto para el Put directo como
        // para el upsert tras expirar el cooldown, y ambos deben validar
        // antes de tocar el agregado de Professor más abajo.
        $tags = $this->resolveTags($input->tags);

        $scoreDelta = $input->scoreGlobal - $review->getScoreGlobal();

        $this->applyInput($review, $input);
        $review->setTags($tags);
        $review->setUpdatedAt(new \DateTime());

        $review->getProfessorSubject()->getProfessor()->applyReviewScoreDelta($scoreDelta);

        $this->entityManager->flush();

        return ReviewOutputProvider::map($review);
    }

    /**
     * No toca professorSubject a propósito: ni el upsert tras cooldown ni el
     * Put deben poder mover una reseña a otro profesor/asignatura.
     */
    private function applyInput(Review $review, ReviewInput $input): void
    {
        $review->setScoreGlobal($input->scoreGlobal)
            ->setScoreEase($input->scoreEase)
            ->setScoreLearning($input->scoreLearning)
            ->setDescription($input->description)
            ->setTips($input->tips)
            ->setAcademicYear($input->academicYear);
    }
}
