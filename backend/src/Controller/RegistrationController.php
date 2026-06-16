<?php

namespace App\Controller;

use App\Dto\RegisterInput;
use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class RegistrationController
{
    public function __construct(
        private readonly SerializerInterface $serializer,
        private readonly ValidatorInterface $validator,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly EntityManagerInterface $em,
        private readonly UserRepository $userRepository,
        private readonly MailerInterface $mailer,
    ) {
    }

    #[Route('/register', name: 'app_register', methods: ['POST'])]
    public function register(Request $request): JsonResponse
    {
        $input = $this->serializer->deserialize($request->getContent(), RegisterInput::class, 'json');

        $violations = $this->validator->validate($input);
        if (\count($violations) > 0) {
            $errors = [];
            foreach ($violations as $violation) {
                $errors[$violation->getPropertyPath()] = $violation->getMessage();
            }

            return new JsonResponse(['errors' => $errors], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $user = new User();
        $user->setEmail($input->email)
            ->setUsername($input->username)
            ->setPassword($this->passwordHasher->hashPassword($user, $input->plainPassword))
            ->setVerified(false);

        $token = $user->issueVerificationToken();

        $this->em->persist($user);
        $this->em->flush();

        $email = (new Email())
            ->from('no-reply@docentrate.example')
            ->to($user->getEmail())
            ->subject('Verifica tu cuenta de DocentRate')
            ->text(sprintf('Tu token de verificación es: %s', $token));
        $this->mailer->send($email);

        return new JsonResponse(['username' => $user->getUsername()], Response::HTTP_CREATED);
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

        if (null === $user || !$user->isVerificationTokenValid($token)) {
            return new JsonResponse(['error' => 'Token inválido o expirado.'], Response::HTTP_BAD_REQUEST);
        }

        $user->setVerified(true)->clearVerificationToken();
        $this->em->flush();

        return new JsonResponse(['verified' => true]);
    }
}
