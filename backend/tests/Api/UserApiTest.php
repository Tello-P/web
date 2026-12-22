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
            ->setUsername('integration-anon')
            ->setPassword('irrelevant-hash');

        $em->persist($user);
        $em->flush();

        // El item pasó a exigir ROLE_USER (el censo público se cerró), así
        // que la fuga se comprueba con un usuario autenticado distinto: es
        // el escenario real, alguien logueado mirando la ficha de otro.
        $token = $this->jwtFor($client, $em, $hasher, 'integration-reader@uni.example');

        $response = $client->request('GET', '/api/users/'.$user->getId(), [
            'auth_bearer' => $token,
            'headers' => ['Accept' => 'application/ld+json'],
        ]);

        self::assertResponseIsSuccessful();

        $data = $response->toArray();

        self::assertSame('integration-anon', $data['username']);
        self::assertArrayNotHasKey('email', $data);
        self::assertArrayNotHasKey('password', $data);
        self::assertStringNotContainsString('integration-test@uni.example', $response->getContent());
    }

    public function testChangingTheAliasIsPersisted(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $token = $this->jwtFor($client, $em, $hasher, 'alias-change@uni.example');
        $user = $em->getRepository(User::class)->findOneBy(['email' => 'alias-change@uni.example']);
        self::assertInstanceOf(User::class, $user);
        $id = $user->getId();

        $client->request('PATCH', '/api/users/'.$id, [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/merge-patch+json'],
            'body' => json_encode(['username' => 'alias-nuevo'], \JSON_THROW_ON_ERROR),
        ]);
        self::assertResponseIsSuccessful();

        // Se relee de la base: la respuesta ya decía el alias nuevo cuando no
        // se guardaba.
        $em->clear();
        self::assertSame('alias-nuevo', $em->find(User::class, $id)?->getUsername());
    }

    public function testCannotChangeSomeoneElsesAliasNorTakeAnExistingOne(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $other = $this->createVerifiedUser($em, $hasher, 'alias-other@uni.example');
        $token = $this->jwtFor($client, $em, $hasher, 'alias-mine@uni.example');
        $mine = $em->getRepository(User::class)->findOneBy(['email' => 'alias-mine@uni.example']);
        self::assertInstanceOf(User::class, $mine);

        foreach ([[$other->getId(), 'robado', 403], [$mine->getId(), $other->getUsername(), 409]] as [$id, $alias, $status]) {
            $client->request('PATCH', '/api/users/'.$id, [
                'auth_bearer' => $token,
                'headers' => ['Content-Type' => 'application/merge-patch+json'],
                'body' => json_encode(['username' => $alias], \JSON_THROW_ON_ERROR),
            ]);
            self::assertResponseStatusCodeSame($status);
        }
    }
}
