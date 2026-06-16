<?php

namespace App\Tests\Api;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class AuthenticationTest extends WebTestCase
{
    private function createUser(EntityManagerInterface $em, UserPasswordHasherInterface $hasher, string $email, bool $verified, bool $banned = false): User
    {
        $user = new User();
        $user->setEmail($email)->setUsername(str_replace(['@', '.'], '-', $email));
        $user->setPassword($hasher->hashPassword($user, 'a-strong-password'));
        $user->setVerified($verified)->setBanned($banned);

        $em->persist($user);
        $em->flush();

        return $user;
    }

    private function login(\Symfony\Bundle\FrameworkBundle\KernelBrowser $client, string $email): void
    {
        $client->request('POST', '/login', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode([
            'email' => $email,
            'password' => 'a-strong-password',
        ], JSON_THROW_ON_ERROR));
    }

    public function testLoginWithVerifiedAccountReturnsAccessAndRefreshTokens(): void
    {
        $client = self::createClient();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $this->createUser($em, $hasher, 'verified@uni.example', verified: true);

        $this->login($client, 'verified@uni.example');

        self::assertResponseIsSuccessful();
        $data = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertArrayHasKey('token', $data);
        self::assertArrayHasKey('refresh_token', $data);
    }

    public function testLoginWithUnverifiedAccountIsRejected(): void
    {
        $client = self::createClient();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $this->createUser($em, $hasher, 'unverified@uni.example', verified: false);

        $this->login($client, 'unverified@uni.example');

        self::assertContains($client->getResponse()->getStatusCode(), [401, 403]);
    }

    public function testLoginWithBannedAccountIsRejected(): void
    {
        $client = self::createClient();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $this->createUser($em, $hasher, 'banned@uni.example', verified: true, banned: true);

        $this->login($client, 'banned@uni.example');

        self::assertContains($client->getResponse()->getStatusCode(), [401, 403]);
    }

    public function testRefreshTokenIsSingleUseAndRotates(): void
    {
        $client = self::createClient();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $this->createUser($em, $hasher, 'rotate@uni.example', verified: true);
        $this->login($client, 'rotate@uni.example');

        self::assertResponseIsSuccessful();
        $loginData = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        $firstRefreshToken = $loginData['refresh_token'];

        // Primer uso: debe funcionar y devolver un refresh token DISTINTO (rotación).
        $client->request('POST', '/token/refresh', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode([
            'refresh_token' => $firstRefreshToken,
        ], JSON_THROW_ON_ERROR));

        self::assertResponseIsSuccessful();
        $refreshData = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        $secondRefreshToken = $refreshData['refresh_token'];
        self::assertNotSame($firstRefreshToken, $secondRefreshToken);

        // Segundo uso del MISMO token original: debe fallar, ya fue invalidado (single_use).
        $client->request('POST', '/token/refresh', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode([
            'refresh_token' => $firstRefreshToken,
        ], JSON_THROW_ON_ERROR));

        self::assertFalse($client->getResponse()->isSuccessful());
    }
}
