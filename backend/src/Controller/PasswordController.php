<?php

namespace App\Controller;

use App\Dto\PasswordChangeInput;
use App\Dto\PasswordResetInput;
use App\Dto\PasswordResetRequestInput;
use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Cambio y recuperación de contraseña.
 *
 * No existía ninguno de los dos: la pantalla de ajustes remitía a un correo
 * de soporte que nadie atiende, así que olvidar la contraseña equivalía a
 * perder la cuenta y no había forma de rotar una contraseña comprometida.
 */
final class PasswordController extends AbstractController
{
    public function __construct(
        private readonly SerializerInterface $serializer,
        private readonly ValidatorInterface $validator,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly EntityManagerInterface $em,
        private readonly UserRepository $users,
        private readonly MailerInterface $mailer,
        private readonly RateLimiterFactory $passwordResetLimiter,
        #[Autowire(env: 'FRONTEND_BASE_URL')]
        private readonly string $frontendBaseUrl,
        #[Autowire(env: 'MAIL_FROM')]
        private readonly string $mailFrom,
    ) {
    }

    #[Route('/password/change', name: 'app_password_change', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function change(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();

        $input = $this->serializer->deserialize($request->getContent(), PasswordChangeInput::class, 'json');
        if (null !== $errors = $this->violationsOf($input)) {
            return $errors;
        }

        // Exigir la contraseña actual, aunque haya sesión: sin esto, un token
        // robado o una sesión abierta en un equipo ajeno bastarían para
        // quedarse con la cuenta de forma permanente.
        if (!$this->passwordHasher->isPasswordValid($user, $input->currentPassword)) {
            return new JsonResponse(['errors' => ['currentPassword' => 'La contraseña actual no es correcta.']], Response::HTTP_FORBIDDEN);
        }

        $user->setPassword($this->passwordHasher->hashPassword($user, $input->newPassword));
        $this->em->flush();

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }

    #[Route('/password/reset-request', name: 'app_password_reset_request', methods: ['POST'])]
    public function requestReset(Request $request): JsonResponse
    {
        $limiter = $this->passwordResetLimiter->create($request->getClientIp() ?? 'unknown');
        if (!$limiter->consume(1)->isAccepted()) {
            throw new TooManyRequestsHttpException(null, 'Demasiadas solicitudes de recuperación. Inténtalo más tarde.');
        }

        $input = $this->serializer->deserialize($request->getContent(), PasswordResetRequestInput::class, 'json');
        if (null !== $errors = $this->violationsOf($input)) {
            return $errors;
        }

        $user = $this->users->findOneBy(['email' => $input->email]);

        // Respuesta idéntica exista o no la cuenta, y esté o no dada de baja:
        // distinguirlas convertiría este endpoint en un oráculo para saber
        // qué correos están registrados en un sitio de reseñas anónimas.
        if (null !== $user && !$user->isDeleted() && !$user->isBanned()) {
            $token = $user->issuePasswordResetToken();
            $this->em->flush();
            $this->sendResetEmail($user->getEmail(), $token);
        }

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }

    #[Route('/password/reset', name: 'app_password_reset', methods: ['POST'])]
    public function reset(Request $request): JsonResponse
    {
        $input = $this->serializer->deserialize($request->getContent(), PasswordResetInput::class, 'json');
        if (null !== $errors = $this->violationsOf($input)) {
            return $errors;
        }

        $user = $this->users->findOneBy(['passwordResetToken' => $input->token]);

        if (null === $user || $user->isDeleted() || !$user->isPasswordResetTokenValid($input->token)) {
            return new JsonResponse(['errors' => ['token' => 'Enlace inválido o caducado.']], Response::HTTP_BAD_REQUEST);
        }

        $user->setPassword($this->passwordHasher->hashPassword($user, $input->newPassword))
            ->clearPasswordResetToken();

        // Recuperar la contraseña acredita el control del buzón, que es
        // justo lo que verifica el alta: si quedó a medias, se da por hecha.
        $user->setVerified(true);

        $this->em->flush();

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }

    private function violationsOf(object $input): ?JsonResponse
    {
        $violations = $this->validator->validate($input);
        if (0 === \count($violations)) {
            return null;
        }

        $errors = [];
        foreach ($violations as $violation) {
            $errors[$violation->getPropertyPath()] = $violation->getMessage();
        }

        return new JsonResponse(['errors' => $errors], Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    private function sendResetEmail(string $to, string $token): void
    {
        $link = sprintf('%s/reset-password?token=%s', rtrim($this->frontendBaseUrl, '/'), urlencode($token));

        $email = (new Email())
            ->from($this->mailFrom)
            ->to($to)
            ->subject('Recupera tu contraseña de DocentRate')
            ->text(sprintf(
                "Has pedido recuperar tu contraseña. Abre este enlace para elegir una nueva:\n\n%s\n\n".
                "El enlace caduca en 1 hora y solo puede usarse una vez.\nSi no has sido tú, ignora este mensaje: tu contraseña actual sigue siendo válida.\n",
                $link,
            ));

        $this->mailer->send($email);
    }
}
