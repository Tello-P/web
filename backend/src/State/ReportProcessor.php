<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\ReportInput;
use App\Entity\Professor;
use App\Entity\Report;
use App\Entity\Review;
use App\Entity\User;
use App\Repository\ProfessorRepository;
use App\Repository\ReviewRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Uid\Uuid;

/**
 * POST /reports (Sprint 5, I5.1). El índice único parcial (ver migración) es
 * la barrera real contra denuncias duplicadas del mismo reporter al mismo
 * contenido mientras esté pendiente; este processor no hace un pre-check de
 * "¿ya existe?" antes de insertar — exactamente igual que
 * ReviewProcessor::createOrCooldown en su rama de creación nueva (I3.2),
 * captura UniqueConstraintViolationException -> 409 directamente sobre el
 * INSERT, sin una consulta de lectura previa que solo añadiría una ventana
 * de carrera más sin aportar nada (el catch ya cubre el caso "no existe
 * todavía" Y el caso "carrera con otra petición simultánea").
 *
 * @implements ProcessorInterface<ReportInput, Report>
 */
final class ReportProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ReviewRepository $reviews,
        private readonly ProfessorRepository $professors,
        private readonly Security $security,
        private readonly RateLimiterFactory $reportCreateLimiter,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Report
    {
        $user = $this->security->getUser();
        \assert($user instanceof User);
        \assert(null !== $data->reason); // Assert\NotNull en ReportInput ya lo garantiza tras la validación

        // Sprint 6 (I6.3): clave por usuario autenticado (ROLE_USER ya
        // exigido por la operación POST de Report).
        $limiter = $this->reportCreateLimiter->create((string) $user->getId());
        if (!$limiter->consume(1)->isAccepted()) {
            throw new TooManyRequestsHttpException(null, 'Demasiadas denuncias creadas en poco tiempo. Inténtalo más tarde.');
        }

        $report = new Report();
        $report->setReporter($user)->setReason($data->reason)->setReasonOtherText($data->reasonOtherText);

        if (null !== $data->review && '' !== $data->review) {
            $report->setReview($this->resolveReview($data->review));
        } else {
            $report->setProfessor($this->resolveProfessor($data->professor));
        }

        $this->entityManager->persist($report);

        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException) {
            throw new ConflictHttpException('Ya tienes una denuncia pendiente sobre este mismo contenido.');
        }

        return $report;
    }

    private function resolveReview(string $iri): Review
    {
        $id = basename($iri);
        $uuid = Uuid::isValid($id) ? Uuid::fromString($id) : null;
        $review = null !== $uuid ? $this->reviews->find($uuid) : null;

        if (null === $review) {
            throw new NotFoundHttpException('Review no encontrada.');
        }

        return $review;
    }

    private function resolveProfessor(?string $iri): Professor
    {
        $id = null !== $iri ? basename($iri) : null;
        $uuid = null !== $id && Uuid::isValid($id) ? Uuid::fromString($id) : null;
        $professor = null !== $uuid ? $this->professors->find($uuid) : null;

        if (null === $professor) {
            throw new NotFoundHttpException('Professor no encontrado.');
        }

        return $professor;
    }
}
