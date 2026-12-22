<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\UserUpdateInput;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * PATCH /users/{id} (solo el propio usuario, security en la operación).
 * Permite cambiar únicamente el nombre de usuario.
 *
 * @implements ProcessorInterface<UserUpdateInput, User>
 */
final class UserUpdateProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly Security $security,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): User
    {
        // El usuario de la sesión, que Doctrine sí gestiona. previous_data es un
        // clon: modificarlo devolvía 200 con el alias nuevo sin guardar nada.
        // La operación ya exige que el recurso sea el propio usuario.
        $user = $this->security->getUser();
        \assert($user instanceof User);

        // $username es nullable en el input (un PATCH puede no traerlo) pero
        // NotBlank lo rechaza antes de llegar aquí; el guard existe para que
        // el tipo cuadre sin un assert que PHPStan no puede verificar.
        if (null === $data->username) {
            throw new \LogicException('UserUpdateInput::$username no debería ser null tras la validación.');
        }

        $user->setUsername($data->username);

        try {
            $this->entityManager->flush();
        } catch (\Doctrine\DBAL\Exception\UniqueConstraintViolationException) {
            throw new ConflictHttpException('Ese nombre de usuario ya está en uso.');
        }

        return $user;
    }
}
