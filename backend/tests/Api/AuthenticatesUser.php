<?php

namespace App\Tests\Api;

use ApiPlatform\Symfony\Bundle\Test\Client;
use App\Entity\University;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Helper compartido por los tests de API que necesitan un usuario verificado
 * autenticado (no solo probar el propio /login, como AuthenticationTest).
 * Crea el usuario, hace login y devuelve el JWT para usarlo con
 * `auth_bearer` en las peticiones de escritura/borrado.
 */
trait AuthenticatesUser
{
    /**
     * @param list<string> $roles
     */
    private function createVerifiedUser(EntityManagerInterface $em, UserPasswordHasherInterface $hasher, string $email, array $roles = ['ROLE_USER'], ?University $university = null): User
    {
        $user = new User();
        $user->setEmail($email)->setUsername(str_replace(['@', '.'], '-', $email));
        $user->setPassword($hasher->hashPassword($user, 'a-strong-password'));
        $user->setVerified(true);
        $user->setRoles($roles);
        $user->setUniversity($university);

        $em->persist($user);
        $em->flush();

        return $user;
    }

    /**
     * @param list<string> $roles
     */
    private function jwtFor(Client $client, EntityManagerInterface $em, UserPasswordHasherInterface $hasher, string $email, array $roles = ['ROLE_USER'], ?University $university = null): string
    {
        $this->createVerifiedUser($em, $hasher, $email, $roles, $university);

        $response = $client->request('POST', '/login', [
            'headers' => ['Content-Type' => 'application/json'],
            'body' => json_encode(['email' => $email, 'password' => 'a-strong-password'], \JSON_THROW_ON_ERROR),
        ]);

        /** @var array{token: string} $data */
        $data = $response->toArray();

        return $data['token'];
    }
}
