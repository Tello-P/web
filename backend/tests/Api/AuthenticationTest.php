<?php

namespace App\Tests\Api;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;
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

        // Sprint 6 (I6.3): refresh token lives in an HttpOnly cookie, not in the
        // response body (remove_token_from_body: true in gesdinet config).
        self::assertArrayNotHasKey('refresh_token', $data);
        self::assertNotNull(
            $client->getCookieJar()->get('refresh_token'),
            'Refresh token must be delivered as an HttpOnly Set-Cookie, not in the JSON body.',
        );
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

        // Sprint 6: refresh token is in an HttpOnly cookie — the BrowserKit
        // cookie jar carries it automatically for subsequent requests.
        $firstCookie = $client->getCookieJar()->get('refresh_token');
        self::assertNotNull($firstCookie, 'Login must set a refresh_token cookie.');
        $firstRefreshToken = $firstCookie->getValue();

        // Primer uso: el token viaja automáticamente como cookie; sin body.
        $client->request('POST', '/token/refresh', server: ['CONTENT_TYPE' => 'application/json'], content: '{}');

        self::assertResponseIsSuccessful();
        $secondCookie = $client->getCookieJar()->get('refresh_token');
        self::assertNotNull($secondCookie, 'Refresh must set a rotated refresh_token cookie.');
        $secondRefreshToken = $secondCookie->getValue();
        self::assertNotSame($firstRefreshToken, $secondRefreshToken, 'Each refresh must rotate the token (single_use: true).');

        // Segundo uso del MISMO token original: la cookie del jar ahora contiene
        // el segundo token. Para reproducir el replay, sobreescribimos la cookie
        // con el primer token y volvemos a intentarlo.
        // Se vacía antes el jar: con dos cookies del mismo nombre podría viajar
        // la segunda, y el test no estaría probando el replay.
        $client->getCookieJar()->clear();
        $client->getCookieJar()->set(new Cookie('refresh_token', $firstRefreshToken));
        $client->request('POST', '/token/refresh', server: ['CONTENT_TYPE' => 'application/json'], content: '{}');

        self::assertSame($firstRefreshToken, $client->getRequest()->cookies->get('refresh_token'));
        self::assertFalse($client->getResponse()->isSuccessful(), 'Replayed refresh token must be rejected (single_use: true).');
    }
}
