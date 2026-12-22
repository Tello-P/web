<?php

namespace App\Tests\Api;

use ApiPlatform\Symfony\Bundle\Test\ApiTestCase;
use App\Entity\Degree;
use App\Entity\University;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * I2.1: University pasa de entidad parcial a recurso completo. Escritura
 * (Post/Put/Delete) solo ROLE_ADMIN; lectura abierta pero sin emailDomain
 * (salvo admin, que lo necesita para editar) para no facilitar enumerar dominios válidos
 * de registro. Borrar una University con Degrees dependientes debe dar 409
 * (ON DELETE RESTRICT), nunca 500.
 */
final class UniversityApiTest extends ApiTestCase
{
    use AuthenticatesUser;

    protected static ?bool $alwaysBootKernel = true;

    private function persistUniversity(EntityManagerInterface $em, string $domain): University
    {
        $university = new University();
        $university->setName('Universidad de Pruebas')->setAcronym('UDP')->setEmailDomain($domain);
        $em->persist($university);
        $em->flush();

        return $university;
    }

    public function testRoleUserCannotCreateUniversity(): void
    {
        $client = self::createClient();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $token = $this->jwtFor($client, $em, $hasher, 'user-create-uni@uni.example');

        $client->request('POST', '/api/universities', [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode(['name' => 'Hackeada', 'acronym' => 'HCK', 'emailDomain' => 'hack.example'], \JSON_THROW_ON_ERROR),
        ]);

        self::assertResponseStatusCodeSame(403);
    }

    public function testRoleAdminCanCreateUniversity(): void
    {
        $client = self::createClient();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $token = $this->jwtFor($client, $em, $hasher, 'admin-create-uni@uni.example', ['ROLE_ADMIN']);

        $client->request('POST', '/api/universities', [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode(['name' => 'Universidad Admin', 'acronym' => 'UAD', 'emailDomain' => 'uad.example'], \JSON_THROW_ON_ERROR),
        ]);

        self::assertResponseStatusCodeSame(201);
    }

    public function testRoleUserCannotEditOrDeleteUniversity(): void
    {
        $client = self::createClient();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $university = $this->persistUniversity($em, 'uni-put-delete.example');
        $token = $this->jwtFor($client, $em, $hasher, 'user-edit-uni@uni.example');

        $client->request('PUT', '/api/universities/'.$university->getId(), [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode(['name' => 'Renombrada'], \JSON_THROW_ON_ERROR),
        ]);
        self::assertResponseStatusCodeSame(403);

        $client->request('DELETE', '/api/universities/'.$university->getId(), ['auth_bearer' => $token]);
        self::assertResponseStatusCodeSame(403);
    }

    public function testAnonymousCanReadUniversityButNeverSeesEmailDomain(): void
    {
        $client = self::createClient();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);

        $university = $this->persistUniversity($em, 'uni-read.example');

        $response = $client->request('GET', '/api/universities/'.$university->getId(), [
            'headers' => ['Accept' => 'application/ld+json'],
        ]);

        self::assertResponseIsSuccessful();
        $data = $response->toArray();
        self::assertSame('Universidad de Pruebas', $data['name']);
        self::assertArrayNotHasKey('emailDomain', $data);
        self::assertStringNotContainsString('uni-read.example', $response->getContent());
    }

    public function testRoleAdminDeletingUniversityWithExistingDegreeReturns409NotServerError(): void
    {
        $client = self::createClient();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $university = $this->persistUniversity($em, 'uni-restrict.example');
        $degree = new Degree();
        $degree->setName('Grado Dependiente')->setUniversity($university);
        $em->persist($degree);
        $em->flush();

        $token = $this->jwtFor($client, $em, $hasher, 'admin-delete-uni@uni.example', ['ROLE_ADMIN']);

        $client->request('DELETE', '/api/universities/'.$university->getId(), ['auth_bearer' => $token]);

        self::assertResponseStatusCodeSame(409);
    }

    public function testOnlyAdminsReadTheEmailDomain(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $id = $this->persistUniversity($em, 'solo-admin.example')->getId();
        $userToken = $this->jwtFor($client, $em, $hasher, 'domain-user@uni.example');
        $adminToken = $this->jwtFor($client, $em, $hasher, 'domain-admin@uni.example', ['ROLE_ADMIN']);

        // El admin primero: si algo se cacheara, se filtraría a los demás.
        $data = $client->request('GET', '/api/universities/'.$id, ['auth_bearer' => $adminToken])->toArray();
        self::assertSame('solo-admin.example', $data['emailDomain']);

        self::assertArrayNotHasKey('emailDomain', $client->request('GET', '/api/universities/'.$id, ['auth_bearer' => $userToken])->toArray());
        self::assertArrayNotHasKey('emailDomain', $client->request('GET', '/api/universities/'.$id)->toArray());
        self::assertStringNotContainsString('solo-admin.example', $client->request('GET', '/api/universities')->getContent());
    }
}
