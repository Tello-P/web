<?php

namespace App\Tests\Api;

use ApiPlatform\Symfony\Bundle\Test\ApiTestCase;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Test de integración real: golpea el endpoint /api/users/{id} en lugar de
 * serializar en aislado. La fuga de email/password se produciría aquí si el
 * recurso API Platform no fijase normalizationContext con grupos explícitos.
 */
final class UserApiTest extends ApiTestCase
{
    protected static ?bool $alwaysBootKernel = true;

    public function testGetUserNeverExposesEmailOrPassword(): void
    {
        $client = self::createClient();

        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);

        $user = new User();
        $user->setEmail('integration-test@uni.example')
            ->setUsername('integration-anon')
            ->setPassword('irrelevant-hash');

        $em->persist($user);
        $em->flush();

        $response = $client->request('GET', '/api/users/'.$user->getId(), [
            'headers' => ['Accept' => 'application/ld+json'],
        ]);

        self::assertResponseIsSuccessful();

        $data = $response->toArray();

        self::assertSame('integration-anon', $data['username']);
        self::assertArrayNotHasKey('email', $data);
        self::assertArrayNotHasKey('password', $data);
        self::assertStringNotContainsString('integration-test@uni.example', $response->getContent());
    }
}
