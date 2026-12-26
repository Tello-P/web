<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\ReviewInput;
use App\ApiResource\ReviewOutput;
use App\Entity\ProfessorSubject;
use App\Entity\Review;
use App\Entity\ReviewTag;
use App\Entity\User;
use App\Enum\Attendance;
use App\Enum\ProfessorStatus;
use App\Exception\ReviewAlreadyExistsException;
use App\Repository\ReviewRepository;
use App\Repository\ReviewTagRepository;
use App\Service\ReviewAggregate;
use App\Service\ReviewOutputMapper;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Uid\Uuid;

/**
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
        private readonly ReviewOutputMapper $reviewOutput,
        private readonly ReviewAggregate $aggregate,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ReviewOutput
    {
        $user = $this->security->getUser();
        \assert($user instanceof User);

        $id = $uriVariables['id'] ?? null;

        if (null !== $id) {
            // El limiter también en la edición: era la vía por la que el
            // cooldown de 30 días se saltaba entero. Crear una reseña estaba
            // limitado, pero un PUT sobre la propia reseña no tenía ni
            // cooldown ni límite de frecuencia, así que se podía subir y
            // bajar la nota de un profesor tantas veces como se quisiera.
            $this->consumeWriteLimit($user);

            $review = $this->loadEditable($id);
            // Borrarla sí se puede; editarla no serviría de nada.
            if (!\in_array($review->getProfessorSubject()->getAvailability(), ['public', 'pending'], true)) {
                throw new ConflictHttpException('Esta reseña ya no se puede editar: la ficha o la asignatura se han retirado.');
            }

            return $this->update($review, $data);
        }

        return $this->createOrCooldown($data, $user);
    }

    private function consumeWriteLimit(User $user): void
    {
        $limiter = $this->reviewCreateLimiter->create((string) $user->getId());
        if (!$limiter->consume(1)->isAccepted()) {
            throw new TooManyRequestsHttpException(null, 'Demasiadas reseñas creadas o editadas en poco tiempo. Inténtalo más tarde.');
        }
    }

    private function loadEditable(string|Uuid $id): Review
    {
        $uuid = $id instanceof Uuid ? $id : (Uuid::isValid($id) ? Uuid::fromString($id) : null);
        $review = null !== $uuid ? $this->reviews->find($uuid) : null;

        if (null === $review || null !== $review->getDeletedAt()) {
            throw new NotFoundHttpException();
        }

        return $review;
    }

    private function createOrCooldown(ReviewInput $input, User $user): ReviewOutput
    {
        $this->consumeWriteLimit($user);

        $professorSubject = $input->professorSubject;
        \assert(null !== $professorSubject);

        $this->assertCanReview($user, $professorSubject);

        $existing = $this->reviews->findOneForPair($user, $professorSubject);

        if (null !== $existing) {
            $daysSinceUpdate = $existing->getUpdatedAt()->diff(new \DateTime())->days;
            if ($daysSinceUpdate < self::COOLDOWN_DAYS) {
                throw new ReviewAlreadyExistsException($existing->getId());
            }

            return $this->update($existing, $input);
        }

        // Borrar la reseña y crear otra es legítimo, salvo si la borrada estaba
        // oculta: sería la forma de saltarse la moderación.
        if ($this->reviews->hasDeletedHiddenForPair($user, $professorSubject)) {
            throw new ConflictHttpException('Tu reseña anterior fue retirada por moderación. No puedes publicar otra sobre este profesor en esta asignatura.');
        }

        $review = new Review();
        $review->setUser($user)->setProfessorSubject($professorSubject);
        $review->setTags($this->resolveTags($input, $review));
        $this->applyInput($review, $input);

        $this->aggregate->addIfCounts($review);

        $this->entityManager->persist($review);

        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException) {
            throw new ConflictHttpException('Reseña ya existente, recarga e inténtalo de nuevo.');
        }

        return $this->reviewOutput->map($review);
    }

    private function assertCanReview(User $user, ProfessorSubject $professorSubject): void
    {
        // Mismo 404 para todos los motivos: no se dice por qué un docente ya no está.
        if (\in_array($professorSubject->getProfessor()->getStatus(), [ProfessorStatus::Hidden, ProfessorStatus::Rejected], true)) {
            throw new NotFoundHttpException('Este docente no está disponible.');
        }

        $university = $professorSubject->getSubject()->getDegree()->getUniversity();
        if (true !== $user->getUniversity()?->getId()->equals($university->getId())) {
            throw new AccessDeniedHttpException('Solo puedes reseñar a docentes de tu universidad.');
        }
    }

    private function update(Review $review, ReviewInput $input): ReviewOutput
    {
        // Antes que nada: un 422 no puede dejar la reseña ni la media a medias.
        $tags = $this->resolveTags($input, $review);

        $previousScore = $review->getScoreGlobal();
        $this->applyInput($review, $input);
        $review->setTags($tags);
        $review->setUpdatedAt(new \DateTime());

        $this->aggregate->applyDeltaIfCounts($review, $review->getScoreGlobal() - $previousScore);

        $this->entityManager->flush();

        return $this->reviewOutput->map($review);
    }

    /**
     * El formato, el tope y los repetidos ya los valida ReviewInput. Una
     * etiqueta retirada solo se admite si la reseña ya la llevaba: retirar una
     * del catálogo no debe obligar a su autor a quitarla para editar una nota.
     *
     * @return list<ReviewTag>
     */
    private function resolveTags(ReviewInput $input, Review $review): array
    {
        if ([] === $input->tags) {
            return [];
        }

        $ids = [];
        foreach ($input->tags as $iri) {
            $ids[] = Uuid::fromString(basename($iri));
        }

        $tags = $this->reviewTags->findBy(['id' => $ids]);

        if (\count($tags) !== \count($ids)) {
            throw new UnprocessableEntityHttpException('Alguna de las etiquetas no existe en el catálogo.');
        }

        foreach ($tags as $tag) {
            if (!$tag->isActive() && !$review->getTags()->contains($tag)) {
                throw new UnprocessableEntityHttpException(sprintf('La etiqueta "%s" está retirada del catálogo y ya no se puede elegir.', $tag->getName()));
            }
        }

        return $tags;
    }

    private function applyInput(Review $review, ReviewInput $input): void
    {
        // Obligatorias: ya validadas por ReviewInput.
        \assert(null !== $input->scoreGlobal && null !== $input->scoreDifficulty && null !== $input->scoreWorkload && null !== $input->academicYear);

        $review->setScoreGlobal($input->scoreGlobal)
            ->setScoreDifficulty($input->scoreDifficulty)
            ->setScoreWorkload($input->scoreWorkload)
            ->setAcademicYear($input->academicYear)
            ->setAttendance(null !== $input->attendance ? Attendance::from($input->attendance) : null)
            ->setExamIsTest($input->examIsTest)
            ->setWrongAnswerPenalty($input->wrongAnswerPenalty)
            ->setHasPartialExams($input->hasPartialExams)
            ->setAllowsMaterialInExam($input->allowsMaterialInExam)
            ->setSharesSampleExams($input->sharesSampleExams)
            ->setExamMatchesClass($input->examMatchesClass)
            ->setExplainsWell($input->explainsWell)
            ->setAccessible($input->accessible)
            ->setGradesQuickly($input->gradesQuickly)
            ->setHasRecordedClassesOrOnlineMaterial($input->hasRecordedClassesOrOnlineMaterial);
    }
}
