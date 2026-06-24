<?php

namespace App\Controller;

use App\Dto\RegisterInput;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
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
        private readonly RateLimiterFactory $registerLimiter,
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

        $user = new User();
        $user->setEmail($input->email)
            ->setUsername($input->username)
            ->setPassword($this->passwordHasher->hashPassword($user, $input->plainPassword))
            ->setVerified(true);

        $this->em->persist($user);
        $this->em->flush();

        return new JsonResponse(['username' => $user->getUsername()], Response::HTTP_CREATED);
    }

}
