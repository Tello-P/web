<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\DataRequestInput;
use App\Entity\DataRequest;
use App\Entity\Professor;
use App\Repository\ProfessorRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Uid\Uuid;

/**
 * POST /data_requests (Sprint 5, I5.2), público y sin auth. Mitigaciones de
 * abuso:
 *
 * - Honeypot: si viene relleno, se construye el MISMO DataRequest en
 *   memoria (mismo cuerpo de respuesta 2xx) pero NUNCA se persiste ni se
 *   flushea. Un código/cuerpo distinto le daría a un bot una señal para
 *   calibrar y evadir la detección.
 * - Sin enumeración: la respuesta no distingue si el `professor` indicado
 *   existe o no — un IRI que no resuelve simplemente se trata como "no
 *   identificado todavía" (professor queda null), nunca un 404/400 que
 *   confirmaría o negaría su existencia.
 * - Rate limiting por IP (Sprint 6, I6.3): la IP solo se usa como clave
 *   transitoria del limiter (en el storage de Symfony, no en esta
 *   entidad) — DataRequest nunca persiste la IP junto al solicitante.
 *
 * @implements ProcessorInterface<DataRequestInput, DataRequest>
 */
final class DataRequestProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ProfessorRepository $professors,
        private readonly RequestStack $requestStack,
        private readonly RateLimiterFactory $dataRequestCreateLimiter,
        #[Autowire(param: 'data_request.sla_days')]
        private readonly int $dataRequestSlaDays,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): DataRequest
    {
        \assert(null !== $data->type);

        $clientIp = $this->requestStack->getCurrentRequest()?->getClientIp() ?? 'unknown';
        $limiter = $this->dataRequestCreateLimiter->create($clientIp);
        if (!$limiter->consume(1)->isAccepted()) {
            // Mismo 2xx que el honeypot no se aplica aquí: un 429 real no
            // filtra nada sobre si la solicitud habría sido válida, solo
            // sobre el volumen desde esta IP.
            throw new TooManyRequestsHttpException(null, 'Demasiadas solicitudes. Inténtalo más tarde.');
        }

        $dataRequest = new DataRequest();
        $dataRequest->setType($data->type)
            ->setRequesterName($data->requesterName)
            ->setRequesterEmail($data->requesterEmail)
            ->setRequesterMessage($data->message)
            ->setProfessor($this->resolveProfessorWithoutLeaking($data->professor))
            ->setSlaDeadline((new \DateTimeImmutable())->modify(sprintf('+%d days', $this->dataRequestSlaDays)));

        if ('' !== $data->honeypot) {
            // Deliberadamente sin persist()/flush(): la respuesta del
            // controller serializa este objeto igual que si fuera real.
            return $dataRequest;
        }

        $this->entityManager->persist($dataRequest);
        $this->entityManager->flush();

        return $dataRequest;
    }

    private function resolveProfessorWithoutLeaking(?string $iri): ?Professor
    {
        if (null === $iri || '' === $iri) {
            return null;
        }

        $id = basename($iri);

        return Uuid::isValid($id) ? $this->professors->find(Uuid::fromString($id)) : null;
    }
}
