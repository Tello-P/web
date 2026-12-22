<?php

namespace App\Tests\Api;

use ApiPlatform\Symfony\Bundle\Test\ApiTestCase;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Test de integración real: golpea el endpoint /api/users/{id} en lugar de
 * serializar en aislado. La fuga de email/password se produciría aquí si el
 * recurso API Platform no fijase normalizationContext con grupos explícitos.
 */
final class UserApiTest extends ApiTestCase
{
    use AuthenticatesUser;

    protected static ?bool $alwaysBootKernel = true;

    public function testGetUserNeverExposesEmailOrPassword(): void
    {
        $client = self::createClient();
        $client->disableReboot();

        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $user = new User();
        $user->setEmail('integration-test@uni.example')
            ->setPassword('irrelevant-hash');

        $em->persist($user);
        $em->flush();

        $token = $this->jwtFor($client, $em, $hasher, 'integration-reader@uni.example', ['ROLE_ADMIN']);

        $response = $client->request('GET', '/api/users/'.$user->getId(), [
            'auth_bearer' => $token,
            'headers' => ['Accept' => 'application/ld+json'],
        ]);

        self::assertResponseIsSuccessful();

        $data = $response->toArray();

        self::assertSame((string) $user->getId(), $data['id']);
        self::assertArrayNotHasKey('email', $data);
        self::assertArrayNotHasKey('password', $data);
        self::assertStringNotContainsString('integration-test@uni.example', $response->getContent());
    }
}
