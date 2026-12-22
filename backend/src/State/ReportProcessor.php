<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\ReportInput;
use App\Entity\Report;
use App\Entity\User;
use App\Enum\CatalogStatus;
use App\Enum\ProfessorStatus;
use App\Repository\DegreeRepository;
use App\Repository\ProfessorRepository;
use App\Repository\ReviewRepository;
use App\Repository\SubjectRepository;
use App\Service\Notifier;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Uid\Uuid;

/**
 * POST /reports, con o sin cuenta. Solo se denuncia lo que es público: para lo
 * demás, el mismo 404 que si no existiera.
 *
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
        private readonly Security $security,
        private readonly RequestStack $requestStack,
        private readonly RateLimiterFactory $reportCreateLimiter,
        private readonly Notifier $notifier,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Report
    {
        \assert(null !== $data->reason);

        // La IP solo se usa como clave del limiter; nunca se guarda con la denuncia.
        $limiter = $this->reportCreateLimiter->create($this->requestStack->getCurrentRequest()?->getClientIp() ?? 'unknown');
        if (!$limiter->consume(1)->isAccepted()) {
            throw new TooManyRequestsHttpException(null, 'Demasiadas denuncias en poco tiempo. Inténtalo más tarde.');
        }

        $user = $this->security->getUser();
        $report = (new Report())
            ->setReporter($user instanceof User ? $user : null)
            ->setReason($data->reason)
            ->setReasonOtherText(self::nullIfBlank($data->reasonOtherText))
            ->setContactEmail(self::nullIfBlank($data->contactEmail));

        if ('' !== $data->honeypot) {
            // Sin persist() ni correo: el bot recibe la respuesta de siempre.
            return $report;
        }

        $this->setTarget($report, $data);
        $this->entityManager->persist($report);

        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException) {
            throw new ConflictHttpException('Ya tienes una denuncia pendiente sobre este mismo contenido.');
        }

        if (null !== $report->getContactEmail()) {
            $this->notifier->queueAcknowledgement(
                $report->getContactEmail(),
                'Hemos recibido tu denuncia',
                sprintf(
                    "Hola:\n\nHemos recibido tu denuncia el %s. La revisará una persona y te escribiremos con la decisión.\n\nTu correo no es público y solo lo usamos para esto. Si no la has enviado tú, puedes ignorar este mensaje.",
                    $report->getCreatedAt()->format('d/m/Y'),
                ),
            );
            $this->notifier->send();
        }

        return $report;
    }

    private function setTarget(Report $report, ReportInput $data): void
    {
        if (null !== $id = self::idOf($data->professor)) {
            $professor = $this->professors->find($id);
            if (ProfessorStatus::Published === $professor?->getStatus()) {
                $report->setProfessor($professor);

                return;
            }
        } elseif (null !== $id = self::idOf($data->subject)) {
            $subject = $this->subjects->find($id);
            if (CatalogStatus::Published === $subject?->getStatus() && CatalogStatus::Published === $subject->getDegree()->getStatus()) {
                $report->setSubject($subject);

                return;
            }
        } elseif (null !== $id = self::idOf($data->degree)) {
            $degree = $this->degrees->find($id);
            if (CatalogStatus::Published === $degree?->getStatus()) {
                $report->setDegree($degree);

                return;
            }
        } elseif (null !== $id = self::idOf($data->review)) {
            $review = $this->reviews->findReportable($id);
            if (null !== $review) {
                $report->setReview($review);

                return;
            }
        }

        throw new NotFoundHttpException('No encontramos lo que quieres denunciar.');
    }

    private static function idOf(?string $iri): ?Uuid
    {
        $id = basename($iri ?? '');

        return Uuid::isValid($id) ? Uuid::fromString($id) : null;
    }

    private static function nullIfBlank(?string $text): ?string
    {
        $text = trim($text ?? '');

        return '' === $text ? null : $text;
    }
}
