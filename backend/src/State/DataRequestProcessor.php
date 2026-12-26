<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\DataRequestInput;
use App\Entity\DataRequest;
use App\Entity\Professor;
use App\Entity\User;
use App\Enum\DataRequestType;
use App\Enum\DataSubject;
use App\Repository\ProfessorRepository;
use App\Repository\UniversityDomainRepository;
use App\Service\Notifier;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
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
 *   confirmaría o negaría su existencia, ni la IRI en la respuesta (DataRequest).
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
        private readonly Notifier $notifier,
        private readonly Security $security,
        private readonly UniversityDomainRepository $domains,
        #[Autowire(env: 'FRONTEND_BASE_URL')]
        private readonly string $frontendBaseUrl,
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

        \assert(null !== $data->subject);
        $dataRequest = (new DataRequest())
            ->setType($data->type)
            ->setSubject($data->subject)
            ->setAbout(self::nullIfBlank($data->about))
            ->setRequesterMessage(self::nullIfBlank($data->message))
            ->setSlaDeadline((new \DateTimeImmutable())->modify(sprintf('+%d days', $this->dataRequestSlaDays)));

        if (DataSubject::Account === $data->subject) {
            $this->fillFromAccount($dataRequest);
        } else {
            $dataRequest->setRequesterName(trim($data->requesterName))
                ->setRequesterEmail(trim($data->requesterEmail))
                ->setEmailDomain($this->domains->findOneByEmail($data->requesterEmail));
        }
        if (DataSubject::Professor === $data->subject) {
            $dataRequest->setProfessor($this->resolveProfessorWithoutLeaking($data->professor));
        }

        if ('' !== $data->honeypot) {
            // Deliberadamente sin persist()/flush(): la respuesta del
            // controller serializa este objeto igual que si fuera real.
            return $dataRequest;
        }

        $token = null === $dataRequest->getEmailConfirmedAt() ? $dataRequest->issueEmailToken() : null;
        $this->entityManager->persist($dataRequest);
        $this->entityManager->flush();

        null !== $token ? $this->askToConfirm($dataRequest, $token) : $this->notifier->queueForAdmin(...self::adminNotice($dataRequest));
        $this->notifier->send();

        return $dataRequest;
    }

    /**
     * La sesión ya acredita quién es. No se copia su correo: la cola lo enseñaría
     * a los administradores junto a la cuenta (ver CLAUDE.md, regla 1).
     */
    private function fillFromAccount(DataRequest $dataRequest): void
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            throw new AccessDeniedHttpException('Entra en tu cuenta para pedirlo desde ella.');
        }

        $dataRequest->setAccount($user)
            ->setRequesterName('Cuenta de estudiante')
            ->setIdentityVerifiedAt(new \DateTimeImmutable())
            ->confirmEmail();
    }

    /** Hasta que confirme el correo no se avisa al admin: puede ser de otra persona. */
    private function askToConfirm(DataRequest $dataRequest, string $token): void
    {
        $next = DataRequestType::Replica === $dataRequest->getType()
            ? 'Después, una persona de DocentRate se pondrá en contacto contigo para hablarlo y comprobar tu identidad. No publicaremos nada hasta que hayamos acordado el texto contigo.'
            : sprintf('Después comprobaremos que eres la persona a la que se refieren los datos y te contestaremos aquí antes del %s.', $dataRequest->getSlaDeadline()->format('d/m/Y'));

        $this->notifier->queueAcknowledgement(
            $dataRequest->getRequesterEmail(),
            'Confirma tu solicitud en DocentRate',
            sprintf(
                "Hola:\n\nHemos recibido una %s con este correo. Para que la atendamos, abre este enlace y confirma que la has enviado tú:\n\n%s\n\n%s\n\nSi no la has enviado tú, ignora este mensaje: no haremos nada.",
                $dataRequest->getType()->label(),
                rtrim($this->frontendBaseUrl, '/').'/confirmar-solicitud?token='.$token,
                $next,
            ),
        );
    }

    /**
     * Sin datos de la persona: ese buzón queda fuera de una supresión.
     *
     * @return array{string, string}
     */
    public static function adminNotice(DataRequest $dataRequest): array
    {
        return [
            sprintf('Nueva solicitud: %s', $dataRequest->getType()->value),
            sprintf('Ha llegado una %s. Hay que contestar antes del %s. Los datos están en la cola de solicitudes:', $dataRequest->getType()->label(), $dataRequest->getSlaDeadline()->format('d/m/Y')),
        ];
    }

    private static function nullIfBlank(?string $text): ?string
    {
        $text = trim($text ?? '');

        return '' === $text ? null : $text;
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
