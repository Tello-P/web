<?php

namespace App\Tests\Api;

use ApiPlatform\Symfony\Bundle\Test\ApiTestCase;
use App\Entity\Degree;
use App\Entity\Subject;
use App\Entity\University;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * I2.1: Degree admite creación por cualquier ROLE_USER autenticado (a
 * diferencia de University); Put/Delete quedan en ROLE_ADMIN para no abrir
 * una superficie de vandalismo de UGC sin control. Borrar un Degree con
 * Subjects dependientes debe dar 409 (ON DELETE RESTRICT).
 */
final class DegreeApiTest extends ApiTestCase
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

    public function testRoleUserCanCreateDegree(): void
    {
        $client = self::createClient();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $university = $this->persistUniversity($em, 'uni-degree-create.example');
        $token = $this->jwtFor($client, $em, $hasher, 'user-create-degree@uni.example');

        $client->request('POST', '/api/degrees', [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode([
                'name' => 'Grado en Informática',
                'university' => '/api/universities/'.$university->getId(),
            ], \JSON_THROW_ON_ERROR),
        ]);

        self::assertResponseStatusCodeSame(201);
    }

    public function testAnonymousCannotCreateDegree(): void
    {
        $client = self::createClient();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);

        $university = $this->persistUniversity($em, 'uni-degree-anon.example');

        $client->request('POST', '/api/degrees', [
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode([
                'name' => 'Grado Anónimo',
                'university' => '/api/universities/'.$university->getId(),
            ], \JSON_THROW_ON_ERROR),
        ]);

        self::assertResponseStatusCodeSame(401);
    }

    public function testRoleUserCannotEditOrDeleteDegree(): void
    {
        $client = self::createClient();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $university = $this->persistUniversity($em, 'uni-degree-edit.example');
        $degree = new Degree();
        $degree->setName('Grado Original')->setUniversity($university);
        $em->persist($degree);
        $em->flush();

        $token = $this->jwtFor($client, $em, $hasher, 'user-edit-degree@uni.example');

        $client->request('PUT', '/api/degrees/'.$degree->getId(), [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode(['name' => 'Renombrado'], \JSON_THROW_ON_ERROR),
        ]);
        self::assertResponseStatusCodeSame(403);

        $client->request('DELETE', '/api/degrees/'.$degree->getId(), ['auth_bearer' => $token]);
        self::assertResponseStatusCodeSame(403);
    }

    public function testPostDegreeWithNonExistentUniversityIriDoesNotLeakAsConflict(): void
    {
        $client = self::createClient();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $token = $this->jwtFor($client, $em, $hasher, 'user-degree-bad-iri@uni.example');

        $response = $client->request('POST', '/api/degrees', [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode([
                'name' => 'Grado Huérfano',
                'university' => '/api/universities/00000000-0000-7000-8000-000000000000',
            ], \JSON_THROW_ON_ERROR),
        ]);

        // El IRI se resuelve (y falla) en la deserialización, antes de tocar
        // la BD: NUNCA debe devolver 409 (ese código solo aplica al mapeo
        // global de ForeignKeyConstraintViolationException sobre operaciones
        // de borrado, no de inserción con una referencia inválida).
        self::assertNotSame(409, $response->getStatusCode());
        self::assertContains($response->getStatusCode(), [400, 404, 422]);
    }

    public function testRoleAdminDeletingDegreeWithExistingSubjectReturns409(): void
    {
        $client = self::createClient();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $university = $this->persistUniversity($em, 'uni-degree-restrict.example');
        $degree = new Degree();
        $degree->setName('Grado con Asignatura')->setUniversity($university);
        $em->persist($degree);

        $subject = new Subject();
        $subject->setName('Asignatura Dependiente')->setYear(1)->setDegree($degree);
        $em->persist($subject);
        $em->flush();

        $token = $this->jwtFor($client, $em, $hasher, 'admin-delete-degree@uni.example', ['ROLE_ADMIN']);

        $client->request('DELETE', '/api/degrees/'.$degree->getId(), ['auth_bearer' => $token]);

        self::assertResponseStatusCodeSame(409);
    }
}
