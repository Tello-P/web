<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\ReportInput;
use App\Entity\Report;
use App\Entity\Review;
use App\Entity\User;
use App\Repository\DegreeRepository;
use App\Repository\ProfessorRepository;
use App\Repository\ReviewRepository;
use App\Repository\SubjectRepository;
use App\Repository\UserRepository;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Uid\Uuid;

/**
 * @implements ProcessorInterface<ReportInput, Report>
 */
final class ReportProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ReviewRepository $reviews,
        private readonly ProfessorRepository $professors,
        private readonly SubjectRepository $subjects,
        private readonly DegreeRepository $degrees,
        private readonly UserRepository $users,
        private readonly Security $security,
        private readonly RateLimiterFactory $reportCreateLimiter,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Report
    {
        $user = $this->security->getUser();
        \assert($user instanceof User);
        \assert(null !== $data->reason);

        $limiter = $this->reportCreateLimiter->create((string) $user->getId());
        if (!$limiter->consume(1)->isAccepted()) {
            throw new TooManyRequestsHttpException(null, 'Demasiadas denuncias creadas en poco tiempo. Inténtalo más tarde.');
        }

        $report = new Report();
        $report->setReporter($user)->setReason($data->reason)->setReasonOtherText($data->reasonOtherText);

        if (null !== $data->review && '' !== $data->review) {
            $report->setReview($this->resolveReview($data->review));
        } elseif (null !== $data->professor && '' !== $data->professor) {
            $report->setProfessor($this->resolveEntity($data->professor, $this->professors, 'Professor'));
        } elseif (null !== $data->subject && '' !== $data->subject) {
            $report->setSubject($this->resolveEntity($data->subject, $this->subjects, 'Asignatura'));
        } elseif (null !== $data->degree && '' !== $data->degree) {
            $report->setDegree($this->resolveEntity($data->degree, $this->degrees, 'Grado'));
        } elseif (null !== $data->targetUser && '' !== $data->targetUser) {
            $report->setTargetUser($this->resolveEntity($data->targetUser, $this->users, 'Usuario'));
        }

        $this->entityManager->persist($report);

        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException) {
            throw new ConflictHttpException('Ya tienes una denuncia pendiente sobre este mismo contenido.');
        }

        return $report;
    }

    /**
     * Solo reseñas que el público puede ver: aceptar otras confirmaría que
     * existen.
     */
    private function resolveReview(string $iri): Review
    {
        $id = basename($iri);

        return (Uuid::isValid($id) ? $this->reviews->findPublicByPublicId(Uuid::fromString($id)) : null)
            ?? throw new NotFoundHttpException('Reseña no encontrada.');
    }

    /**
     * @template T of object
     *
     * @param ServiceEntityRepository<T> $repo
     *
     * @return T
     */
    private function resolveEntity(string $iri, ServiceEntityRepository $repo, string $label): object
    {
        $id = basename($iri);
        $uuid = Uuid::isValid($id) ? Uuid::fromString($id) : null;
        $entity = null !== $uuid ? $repo->find($uuid) : null;

        if (null === $entity) {
            throw new NotFoundHttpException("$label no encontrado.");
        }

        return $entity;
    }
}
