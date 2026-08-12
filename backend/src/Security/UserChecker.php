<?php

namespace App\Security;

use App\Entity\User;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

final class UserChecker implements UserCheckerInterface
{
    public function checkPreAuth(UserInterface $user): void
    {
        if (!$user instanceof User) {
            return;
        }

        // Antes que nada: una cuenta dada de baja no vuelve. Su contraseña
        // queda inutilizable al anonimizar, pero el guard explícito evita
        // depender de ese detalle.
        if ($user->isDeleted()) {
            throw new CustomUserMessageAccountStatusException('Esta cuenta está dada de baja.');
        }

        if (!$user->isVerified()) {
            throw new CustomUserMessageAccountStatusException('La cuenta todavía no ha sido verificada.');
        }

        if ($user->isBanned()) {
            throw new CustomUserMessageAccountStatusException('La cuenta ha sido suspendida.');
        }
    }

    public function checkPostAuth(UserInterface $user): void
    {
    }
}
