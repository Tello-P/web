<?php

namespace App\Tests\Api;

use ApiPlatform\Symfony\Bundle\Test\ApiTestCase;
use App\Entity\Degree;
use App\Entity\Professor;
use App\Entity\ProfessorSubject;
use App\Entity\Subject;
use App\Entity\University;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * I2.3: ProfessorSubject es el pivote real profesor-asignatura. El
 * constraint único [professor, subject] es la barrera dura; al violarse
 * debe dar 409 (nunca 500), vía el mapeo global de
 * UniqueConstraintViolationException en config/packages/api_platform.yaml.
 * Borrar un Professor o Subject referenciado por una asociación existente
 * también debe dar 409 (ON DELETE NO ACTION), no 500.
 */
final class ProfessorSubjectApiTest extends ApiTestCase
{
    use AuthenticatesUser;

    protected static ?bool $alwaysBootKernel = true;

    private function persistSubject(EntityManagerInterface $em, string $domain): Subject
    {
        $university = new University();
        $university->setName('Universidad de Pruebas')->setAcronym('UDP')->setEmailDomain($domain);
        $em->persist($university);

        $degree = new Degree();
        $degree->setName('Grado de Pruebas')->setUniversity($university);
        $em->persist($degree);

        $subject = new Subject();
        $subject->setName('Asignatura de Pruebas')->setYear(1)->setDegree($degree);
        $em->persist($subject);
        $em->flush();

        return $subject;
    }

    public function testRoleUserCanAssociateProfessorToSubject(): void
    {
        $client = self::createClient();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $subject = $this->persistSubject($em, 'uni-ps-create.example');
        $professor = new Professor();
        $professor->setFullName('Profesor Asociable');
        $em->persist($professor);
        $em->flush();

        $token = $this->jwtFor($client, $em, $hasher, 'user-create-ps@uni.example');

        $client->request('POST', '/api/professor_subjects', [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode([
                'professor' => '/api/professors/'.$professor->getId(),
                'subject' => '/api/subjects/'.$subject->getId(),
            ], \JSON_THROW_ON_ERROR),
        ]);

        self::assertResponseStatusCodeSame(201);
    }

    public function testAnonymousCannotCreateAssociation(): void
    {
        $client = self::createClient();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);

        $subject = $this->persistSubject($em, 'uni-ps-anon.example');
        $professor = new Professor();
        $professor->setFullName('Profesor Anónimo');
        $em->persist($professor);
        $em->flush();

        $client->request('POST', '/api/professor_subjects', [
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode([
                'professor' => '/api/professors/'.$professor->getId(),
                'subject' => '/api/subjects/'.$subject->getId(),
            ], \JSON_THROW_ON_ERROR),
        ]);

        self::assertResponseStatusCodeSame(401);
    }

    public function testDuplicateProfessorSubjectAssociationReturns409NotServerError(): void
    {
        $client = self::createClient();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $subject = $this->persistSubject($em, 'uni-ps-dup.example');
        $professor = new Professor();
        $professor->setFullName('Profesor Duplicado');
        $em->persist($professor);
        $em->flush();

        $existing = new ProfessorSubject();
        $existing->setProfessor($professor)->setSubject($subject);
        $em->persist($existing);
        $em->flush();

        $token = $this->jwtFor($client, $em, $hasher, 'user-dup-ps@uni.example');

        $client->request('POST', '/api/professor_subjects', [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode([
                'professor' => '/api/professors/'.$professor->getId(),
                'subject' => '/api/subjects/'.$subject->getId(),
            ], \JSON_THROW_ON_ERROR),
        ]);

        self::assertResponseStatusCodeSame(409);
    }

    public function testDeletingProfessorReferencedByAssociationReturns409(): void
    {
        $client = self::createClient();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $subject = $this->persistSubject($em, 'uni-ps-restrict.example');
        $professor = new Professor();
        $professor->setFullName('Profesor Referenciado');
        $em->persist($professor);

        $association = new ProfessorSubject();
        $association->setProfessor($professor)->setSubject($subject);
        $em->persist($association);
        $em->flush();

        $token = $this->jwtFor($client, $em, $hasher, 'admin-delete-professor-ref@uni.example', ['ROLE_ADMIN']);

        $client->request('DELETE', '/api/professors/'.$professor->getId(), ['auth_bearer' => $token]);

        self::assertResponseStatusCodeSame(409);
    }
}
