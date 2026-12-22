<?php

namespace App\Tests\Api;

use ApiPlatform\Symfony\Bundle\Test\ApiTestCase;
use App\Entity\Degree;
use App\Entity\University;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * I2.1: Subject sigue el mismo esquema de seguridad que Degree (creación
 * por ROLE_USER, Put/Delete solo ROLE_ADMIN).
 */
final class SubjectApiTest extends ApiTestCase
{
    use AuthenticatesUser;

    protected static ?bool $alwaysBootKernel = true;

    private function persistDegree(EntityManagerInterface $em, string $domain): Degree
    {
        $university = new University();
        $university->setName('Universidad de Pruebas')->setAcronym('UDP');
        $em->persist($university);

        $degree = new Degree();
        $degree->setName('Grado de Pruebas')->setUniversity($university);
        $em->persist($degree);
        $em->flush();

        return $degree;
    }

    public function testRoleUserCanCreateSubject(): void
    {
        $client = self::createClient();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $degree = $this->persistDegree($em, 'uni-subject-create.example');
        $token = $this->jwtFor($client, $em, $hasher, 'user-create-subject@uni.example');

        $client->request('POST', '/api/subjects', [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode([
                'name' => 'Estructuras de Datos',
                'year' => 2,
                'degree' => '/api/degrees/'.$degree->getId(),
            ], \JSON_THROW_ON_ERROR),
        ]);

        self::assertResponseStatusCodeSame(201);
    }

    public function testAnonymousCannotCreateSubject(): void
    {
        $client = self::createClient();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);

        $degree = $this->persistDegree($em, 'uni-subject-anon.example');

        $client->request('POST', '/api/subjects', [
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode([
                'name' => 'Asignatura Anónima',
                'year' => 1,
                'degree' => '/api/degrees/'.$degree->getId(),
            ], \JSON_THROW_ON_ERROR),
        ]);

        self::assertResponseStatusCodeSame(401);
    }

    public function testRoleUserCannotEditOrDeleteSubject(): void
    {
        $client = self::createClient();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $degree = $this->persistDegree($em, 'uni-subject-edit.example');
        // createdBy = null a propósito (Sprint 4, extra): fila "legacy".
        // SubjectVoter::EDIT solo concede a ROLE_ADMIN en ese caso.
        $subject = new \App\Entity\Subject();
        $subject->setName('Asignatura Original')->setYear(1)->setDegree($degree);
        $em->persist($subject);
        $em->flush();

        $token = $this->jwtFor($client, $em, $hasher, 'user-edit-subject@uni.example');

        $client->request('PUT', '/api/subjects/'.$subject->getId(), [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode(['name' => 'Renombrada'], \JSON_THROW_ON_ERROR),
        ]);
        self::assertResponseStatusCodeSame(403);

        $client->request('DELETE', '/api/subjects/'.$subject->getId(), ['auth_bearer' => $token]);
        self::assertResponseStatusCodeSame(403);
    }

    public function testCreatorCanEditOwnSubjectButNotAnothersAndAdminCanEditAny(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $degree = $this->persistDegree($em, 'uni-subject-own-edit.example');
        $creatorToken = $this->jwtFor($client, $em, $hasher, 'creator-subject@uni.example');

        $createResponse = $client->request('POST', '/api/subjects', [
            'auth_bearer' => $creatorToken,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode([
                'name' => 'Asignatura Propia',
                'year' => 1,
                'degree' => '/api/degrees/'.$degree->getId(),
            ], \JSON_THROW_ON_ERROR),
        ]);
        self::assertResponseStatusCodeSame(201);
        $id = $createResponse->toArray()['id'];

        $client->request('PUT', '/api/subjects/'.$id, [
            'auth_bearer' => $creatorToken,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode(['name' => 'Asignatura Propia Renombrada', 'year' => 2], \JSON_THROW_ON_ERROR),
        ]);
        self::assertResponseIsSuccessful();

        $otherToken = $this->jwtFor($client, $em, $hasher, 'intruder-subject@uni.example');
        $client->request('PUT', '/api/subjects/'.$id, [
            'auth_bearer' => $otherToken,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode(['name' => 'Intento Ajeno'], \JSON_THROW_ON_ERROR),
        ]);
        self::assertResponseStatusCodeSame(404, 'Lo ajeno sin aprobar no existe para los demás.');

        $adminToken = $this->jwtFor($client, $em, $hasher, 'admin-subject-own-edit@uni.example', ['ROLE_ADMIN']);
        $client->request('PUT', '/api/subjects/'.$id, [
            'auth_bearer' => $adminToken,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode(['name' => 'Renombrada Por Admin'], \JSON_THROW_ON_ERROR),
        ]);
        self::assertResponseIsSuccessful();
    }
}
