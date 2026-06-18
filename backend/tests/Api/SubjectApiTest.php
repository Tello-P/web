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
        $university->setName('Universidad de Pruebas')->setAcronym('UDP')->setEmailDomain($domain);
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
}
