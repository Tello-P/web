<?php

namespace App\Controller;

use App\Dto\RegisterInput;
use App\Entity\User;
use App\Repository\UniversityDomainRepository;
use App\Repository\UserRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class RegistrationController
{
    // La misma respuesta tenga o no cuenta ese correo.
    private const ACCEPTED = ['verificationSent' => true];

    public function __construct(
        private readonly SerializerInterface $serializer,
        private readonly ValidatorInterface $validator,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly EntityManagerInterface $em,
        private readonly UserRepository $userRepository,
        private readonly UniversityDomainRepository $universityDomains,
        private readonly MailerInterface $mailer,
        private readonly RateLimiterFactory $registerLimiter,
        #[Autowire(env: 'FRONTEND_BASE_URL')]
        private readonly string $frontendBaseUrl,
        #[Autowire(env: 'MAIL_FROM')]
        private readonly string $mailFrom,
    ) {
    }

    #[Route('/register', name: 'app_register', methods: ['POST'])]
    public function register(Request $request): JsonResponse
    {
        // Sprint 6 (I6.3): clave por IP — un registro anónimo todavía no
        // tiene ningún email validado que pueda usarse como clave.
        $limiter = $this->registerLimiter->create($request->getClientIp() ?? 'unknown');
        if (!$limiter->consume(1)->isAccepted()) {
            throw new TooManyRequestsHttpException(null, 'Demasiados registros desde esta IP. Inténtalo más tarde.');
        }

        $input = $this->serializer->deserialize($request->getContent(), RegisterInput::class, 'json');

        $violations = $this->validator->validate($input);
        if (\count($violations) > 0) {
            $errors = [];
            foreach ($violations as $violation) {
                $errors[$violation->getPropertyPath()] = $violation->getMessage();
            }

            return new JsonResponse(['errors' => $errors], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        // La cuenta nace SIN verificar y solo la activa el token que se envía
        // al email institucional (UserChecker rechaza el login hasta
        // entonces). Es la única prueba de que quien se registra controla ese
        // buzón y, con #[UniversityEmail] en RegisterInput, de que pertenece a
        // una universidad registrada — el supuesto sobre el que se sostienen
        // el LIA de reseñas nominales y la política de privacidad.
        $user = $this->userRepository->findOneByEmail($input->email) ?? new User();

        // Se calcula siempre: saltárselo haría más rápida la respuesta cuando
        // el correo ya tiene cuenta.
        $passwordHash = $this->passwordHasher->hashPassword($user, $input->plainPassword);

        // Correo con cuenta activa: misma respuesta que un alta normal y aviso
        // solo a su buzón, como en la recuperación de contraseña. Contestar
        // otra cosa permitiría comprobar quién tiene cuenta.
        if ($user->isVerified()) {
            $this->sendAlreadyRegisteredEmail($user->getEmail());

            return new JsonResponse(self::ACCEPTED, Response::HTTP_CREATED);
        }

        // Una cuenta sin verificar se rehace con los datos nuevos: es la salida
        // de quien dejó caducar el enlace, y sigue exigiendo abrir el correo.
        $user->setEmail($input->email)
            ->setUniversity($this->universityDomains->findOneByEmail($input->email)?->getUniversity())
            ->setPassword($passwordHash)
            ->setVerified(false);

        $token = $user->issueVerificationToken();

        $this->em->persist($user);
        try {
            $this->em->flush();
        } catch (UniqueConstraintViolationException) {
            // Otra alta simultánea con el mismo correo.
            throw new ConflictHttpException('No se pudo completar el registro. Inténtalo de nuevo.');
        }

        $this->sendVerificationEmail($user->getEmail(), $token);

        return new JsonResponse(self::ACCEPTED, Response::HTTP_CREATED);
    }

    #[Route('/verify-email', name: 'app_verify_email', methods: ['POST'])]
    public function verifyEmail(Request $request): JsonResponse
    {
        /** @var array{token?: string} $payload */
        $payload = json_decode($request->getContent(), true) ?? [];
        $token = $payload['token'] ?? null;

        if (!\is_string($token) || '' === $token) {
            return new JsonResponse(['error' => 'Token requerido.'], Response::HTTP_BAD_REQUEST);
        }

        $user = $this->userRepository->findOneByVerificationToken($token);

        // Mismo mensaje para "no existe" y "expirado": distinguirlos diría a
        // quien prueba tokens al azar cuáles existieron alguna vez.
        if (null === $user || !$user->isVerificationTokenValid($token)) {
            return new JsonResponse(['error' => 'Token inválido o expirado.'], Response::HTTP_BAD_REQUEST);
        }

        $user->setVerified(true)->clearVerificationToken();
        $this->em->flush();

        return new JsonResponse(['verified' => true]);
    }

    /**
     * El enlace apunta al frontend (/verify-email?token=…), que es quien
     * llama a POST /verify-email — VerifyEmailView lee el token de la query
     * string, así que enviar el token suelto dejaba al usuario pegándolo a
     * mano en una URL que nadie le daba.
     */
    private function sendVerificationEmail(string $to, string $token): void
    {
        $link = sprintf('%s/verify-email?token=%s', rtrim($this->frontendBaseUrl, '/'), urlencode($token));

        $email = (new Email())
            ->from($this->mailFrom)
            ->to($to)
            ->subject('Verifica tu cuenta de DocentRate')
            ->text(sprintf(
                "Para activar tu cuenta de DocentRate, abre este enlace:\n\n%s\n\n".
                "El enlace caduca en 24 horas. Si no has sido tú, ignora este mensaje.\n",
                $link,
            ));

        $this->mailer->send($email);
    }

    private function sendAlreadyRegisteredEmail(string $to): void
    {
        $email = (new Email())
            ->from($this->mailFrom)
            ->to($to)
            ->subject('Ya tienes una cuenta en DocentRate')
            ->text(sprintf(
                "Alguien ha intentado registrarse en DocentRate con este correo, que ya tiene cuenta.\n\n".
                "Si has sido tú, inicia sesión o recupera tu contraseña aquí:\n\n%s/reset-password\n\n".
                "Si no has sido tú, ignora este mensaje: tu cuenta no ha cambiado.\n",
                rtrim($this->frontendBaseUrl, '/'),
            ));

        $this->mailer->send($email);
    }
}
