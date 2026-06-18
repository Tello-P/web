<?php

namespace App\Tests\Api;

use ApiPlatform\Symfony\Bundle\Test\ApiTestCase;
use App\Entity\Professor;
use App\Enum\ProfessorStatus;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * I2.2: Professor admite creación por ROLE_USER (nace en 'pending'); Put/
 * Delete solo ROLE_ADMIN. status y los campos de agregado son readable
 * pero nunca writable vía API (ApiProperty writable: false en la entidad),
 * para que un autor no pueda auto-publicarse saltándose la moderación de
 * Sprint 4 ni falsear los agregados que llegan en Sprint 3 (I3.3).
 */
final class ProfessorApiTest extends ApiTestCase
{
    use AuthenticatesUser;

    protected static ?bool $alwaysBootKernel = true;

    public function testRoleUserCanCreateProfessorWithPendingStatusByDefault(): void
    {
        $client = self::createClient();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $token = $this->jwtFor($client, $em, $hasher, 'user-create-professor@uni.example');

        $response = $client->request('POST', '/api/professors', [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode(['fullName' => 'Juan Pérez'], \JSON_THROW_ON_ERROR),
        ]);

        self::assertResponseStatusCodeSame(201);
        $data = $response->toArray();
        self::assertSame('pending', $data['status']);
    }

    public function testAnonymousCannotCreateProfessor(): void
    {
        $client = self::createClient();

        $client->request('POST', '/api/professors', [
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode(['fullName' => 'Anónimo'], \JSON_THROW_ON_ERROR),
        ]);

        self::assertResponseStatusCodeSame(401);
    }

    public function testRoleUserCannotEditOrDeleteProfessor(): void
    {
        $client = self::createClient();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $professor = new Professor();
        $professor->setFullName('Profesor Existente');
        $em->persist($professor);
        $em->flush();

        $token = $this->jwtFor($client, $em, $hasher, 'user-edit-professor@uni.example');

        $client->request('PUT', '/api/professors/'.$professor->getId(), [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode(['fullName' => 'Renombrado'], \JSON_THROW_ON_ERROR),
        ]);
        self::assertResponseStatusCodeSame(403);

        $client->request('DELETE', '/api/professors/'.$professor->getId(), ['auth_bearer' => $token]);
        self::assertResponseStatusCodeSame(403);
    }

    public function testStatusCannotBeOverriddenByClientOnCreate(): void
    {
        $client = self::createClient();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $token = $this->jwtFor($client, $em, $hasher, 'user-status-override@uni.example');

        $response = $client->request('POST', '/api/professors', [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode(['fullName' => 'Intento de Auto-Publicación', 'status' => 'published'], \JSON_THROW_ON_ERROR),
        ]);

        self::assertResponseStatusCodeSame(201);
        $data = $response->toArray();
        self::assertSame('pending', $data['status']);

        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $professor = $em->getRepository(Professor::class)->findOneBy(['fullName' => 'Intento de Auto-Publicación']);
        self::assertNotNull($professor);
        self::assertSame(ProfessorStatus::Pending, $professor->getStatus());
    }

    public function testFullNameRejectsHtmlInjectionButAcceptsAccentsAndHyphens(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $token = $this->jwtFor($client, $em, $hasher, 'user-fullname-regex@uni.example');

        $client->request('POST', '/api/professors', [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode(['fullName' => '<script>alert(1)</script>'], \JSON_THROW_ON_ERROR),
        ]);
        self::assertResponseStatusCodeSame(422);

        $response = $client->request('POST', '/api/professors', [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode(['fullName' => "María José Pérez-García O'Connor"], \JSON_THROW_ON_ERROR),
        ]);
        self::assertResponseStatusCodeSame(201);
        self::assertSame("María José Pérez-García O'Connor", $response->toArray()['fullName']);
    }
}
