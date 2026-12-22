<?php

namespace App\Tests\Api;

use ApiPlatform\Symfony\Bundle\Test\ApiTestCase;
use App\Entity\Degree;
use App\Entity\Professor;
use App\Entity\ProfessorSubject;
use App\Entity\Review;
use App\Entity\Subject;
use App\Entity\University;
use App\Entity\User;
use App\Enum\ProfessorStatus;
use App\Enum\ReviewStatus;
use App\Repository\ReviewRepository;
use App\Service\AcademicYear;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Sprint 3 (I3.2): cooldown de 30 días, upsert tras expirar, soft-delete y
 * los agregados de Professor que dependen de cada uno de esos caminos. Ver
 * App\State\ReviewProcessor / App\State\ReviewDeleteProcessor.
 */
final class ReviewWriteApiTest extends ApiTestCase
{
    use AuthenticatesUser;

    protected static ?bool $alwaysBootKernel = true;

    private function persistProfessorSubject(EntityManagerInterface $em, string $domain): ProfessorSubject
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

        $professor = new Professor();
        // Published a propósito (Sprint 4, I4.4): visibilidad de Review
        // encadenada al status de su Professor.
        $professor->setFullName('Profesor de Pruebas')->setStatus(ProfessorStatus::Published);
        $em->persist($professor);

        $professorSubject = new ProfessorSubject();
        $professorSubject->setProfessor($professor)->setSubject($subject);
        $em->persist($professorSubject);

        return $professorSubject;
    }

    private function reloadPair(EntityManagerInterface $em, ProfessorSubject $ps): ProfessorSubject
    {
        $em->clear();
        $reloaded = $em->find(ProfessorSubject::class, $ps->getId());
        self::assertInstanceOf(ProfessorSubject::class, $reloaded);

        return $reloaded;
    }

    private function reviewBody(ProfessorSubject $ps, int $score = 8): string
    {
        return json_encode([
            'professorSubject' => '/api/professor_subjects/'.$ps->getId(),
            'scoreGlobal' => $score,
            'scoreDifficulty' => 7,
            'scoreWorkload' => 9,
            'academicYear' => AcademicYear::current(), 'attested' => true,
        ], \JSON_THROW_ON_ERROR);
    }

    public function testSecondPostWithin30DaysReturns409WithTheExistingReviewId(): void
    {
        $client = self::createClient();
        $client->disableReboot(); // mismo contenedor/EM en todas las peticiones de este test
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $ps = $this->persistProfessorSubject($em, 'uni-cooldown.example');
        $em->flush();
        $token = $this->jwtFor($client, $em, $hasher, 'cooldown@uni.example', university: $ps->getSubject()->getDegree()->getUniversity());

        $client->request('POST', '/api/reviews', [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => $this->reviewBody($ps),
        ]);
        self::assertResponseStatusCodeSame(201);
        $id = $client->getResponse()?->toArray()['id'];

        $response = $client->request('POST', '/api/reviews', [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => $this->reviewBody($ps),
        ]);
        self::assertResponseStatusCodeSame(409);
        $error = $response->toArray(false);
        self::assertSame($id, $error['reviewId']);
        self::assertStringContainsString('Mis reseñas', $error['detail']);
    }

    public function testPostAfterCooldownExpiredUpdatesInPlace(): void
    {
        $client = self::createClient();
        $client->disableReboot(); // mismo contenedor/EM en todas las peticiones de este test
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $ps = $this->persistProfessorSubject($em, 'uni-cooldown-expired.example');
        $em->flush();
        $token = $this->jwtFor($client, $em, $hasher, 'cooldown-expired@uni.example', university: $ps->getSubject()->getDegree()->getUniversity());

        $client->request('POST', '/api/reviews', [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => $this->reviewBody($ps, 6),
        ]);
        self::assertResponseStatusCodeSame(201);

        // Backdatea updatedAt directamente vía EM (no hay vía de API para
        // hacerlo: ver test de abajo que comprueba justo eso).
        $em->clear();
        /** @var ReviewRepository $reviews */
        $reviews = self::getContainer()->get(ReviewRepository::class);
        $review = $reviews->findAll()[0];
        $review->setUpdatedAt(new \DateTime('-31 days'));
        $em->flush();
        $em->clear();

        $client->request('POST', '/api/reviews', [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => $this->reviewBody($ps, 9),
        ]);
        self::assertResponseIsSuccessful();

        $updated = $reviews->findAll()[0];
        self::assertSame(9, $updated->getScoreGlobal());
        self::assertEqualsWithDelta(new \DateTime(), $updated->getUpdatedAt(), 5);
    }

    public function testReviewInputCannotSetStatusOrBackdateUpdatedAt(): void
    {
        $client = self::createClient();
        $client->disableReboot(); // mismo contenedor/EM en todas las peticiones de este test
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $ps = $this->persistProfessorSubject($em, 'uni-no-leak.example');
        $em->flush();
        $token = $this->jwtFor($client, $em, $hasher, 'no-leak@uni.example', university: $ps->getSubject()->getDegree()->getUniversity());

        $body = json_decode($this->reviewBody($ps), true, 512, \JSON_THROW_ON_ERROR);
        $body['status'] = 'hidden';
        $body['updatedAt'] = '2000-01-01T00:00:00+00:00';
        $body['deletedAt'] = '2000-01-01T00:00:00+00:00';

        $client->request('POST', '/api/reviews', [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode($body, \JSON_THROW_ON_ERROR),
        ]);
        self::assertResponseStatusCodeSame(201);

        $em->clear();
        /** @var ReviewRepository $reviews */
        $reviews = self::getContainer()->get(ReviewRepository::class);
        $review = $reviews->findAll()[0];

        self::assertSame(ReviewStatus::Published, $review->getStatus());
        self::assertNull($review->getDeletedAt());
        // Crítico: si updatedAt fuese aceptado del body, esto daría 2000-01-01
        // y el cooldown de 30 días quedaría saltable a voluntad.
        self::assertEqualsWithDelta(new \DateTime(), $review->getUpdatedAt(), 5);
    }

    public function testRaceConditionDuringCreateIsCaughtAsConflictWithoutMovingAggregate(): void
    {
        $client = self::createClient();
        $client->disableReboot(); // mismo contenedor/EM en todas las peticiones de este test
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $ps = $this->persistProfessorSubject($em, 'uni-race.example');
        $em->flush();

        $user = $this->createVerifiedUser($em, $hasher, 'race@uni.example', university: $ps->getSubject()->getDegree()->getUniversity());

        // Fila ya existente "por debajo" del lookup que el processor va a
        // hacer (simulando la carrera: otra petición ya insertó esto entre
        // el lookup y el INSERT de la petición que vamos a probar).
        $existing = new Review();
        $existing->setUser($user)->setProfessorSubject($ps)
            ->setScoreGlobal(7)->setScoreDifficulty(7)->setScoreWorkload(7)->setAcademicYear(2025);
        $ps->addReviewScore(7);
        $em->persist($existing);
        $em->flush();

        $reviewCountBefore = $ps->getReviewCount();

        // Repositorio cuyo lookup siempre falla en encontrar la fila
        // colisionante: así el processor toma el camino "none found ->
        // create" y es el INSERT real (no la rama de cooldown) el que choca
        // contra el constraint único, ejercitando el catch
        // UniqueConstraintViolationException -> 409.
        /** @var ManagerRegistry $registry */
        $registry = self::getContainer()->get(ManagerRegistry::class);
        $blindRepository = new class($registry) extends ReviewRepository {
            public function findOneForPair(User $user, ProfessorSubject $professorSubject): ?Review
            {
                return null;
            }
        };
        self::getContainer()->set(ReviewRepository::class, $blindRepository);

        // Login como el MISMO $user que ya tiene la fila colisionante: el
        // constraint único es [user_id, professor_subject_id], así que la
        // carrera solo es real si quien repite la petición es el mismo
        // usuario (jwtFor() crearía uno nuevo, lo que rompería el escenario).
        $loginResponse = $client->request('POST', '/login', [
            'headers' => ['Content-Type' => 'application/json'],
            'body' => json_encode(['email' => 'race@uni.example', 'password' => 'a-strong-password'], \JSON_THROW_ON_ERROR),
        ]);
        $token = $loginResponse->toArray()['token'];

        $response = $client->request('POST', '/api/reviews', [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => $this->reviewBody($ps, 5),
        ]);

        self::assertResponseStatusCodeSame(409);

        $em->clear();
        /** @var ReviewRepository $reviews */
        $reviews = self::getContainer()->get(ReviewRepository::class);
        // El profesor recargado tras el clear() ya no es el mismo objeto PHP
        // que $ps->getProfessor(); se relee por id para comprobar el estado real.
        $pair = $this->reloadPair($em, $ps);
        self::assertSame($reviewCountBefore, $pair->getReviewCount());
        self::assertCount(1, $reviews->findAll());
    }

    public function testDeleteSoftDeletesAndDecrementsAggregate(): void
    {
        $client = self::createClient();
        $client->disableReboot(); // mismo contenedor/EM en todas las peticiones de este test
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $ps = $this->persistProfessorSubject($em, 'uni-delete.example');
        $em->flush();
        $token = $this->jwtFor($client, $em, $hasher, 'deleter@uni.example', university: $ps->getSubject()->getDegree()->getUniversity());

        $createResponse = $client->request('POST', '/api/reviews', [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => $this->reviewBody($ps, 8),
        ]);
        self::assertResponseStatusCodeSame(201);
        $id = $createResponse->toArray()['id'];

        $pair = $this->reloadPair($em, $ps);
        self::assertSame(1, $pair->getReviewCount());

        $client->request('DELETE', '/api/reviews/'.$id, ['auth_bearer' => $token]);
        self::assertResponseStatusCodeSame(204);

        self::assertSame([], $client->request('GET', '/api/me/reviews', ['auth_bearer' => $token])->toArray()['member']);

        $pair = $this->reloadPair($em, $ps);
        self::assertSame(0, $pair->getReviewCount());
    }

    public function testPutOnSoftDeletedReviewReturns404AndDoesNotMoveAggregate(): void
    {
        $client = self::createClient();
        $client->disableReboot(); // mismo contenedor/EM en todas las peticiones de este test
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $ps = $this->persistProfessorSubject($em, 'uni-put-deleted.example');
        $em->flush();
        $token = $this->jwtFor($client, $em, $hasher, 'put-deleted@uni.example', university: $ps->getSubject()->getDegree()->getUniversity());

        $createResponse = $client->request('POST', '/api/reviews', [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => $this->reviewBody($ps, 8),
        ]);
        $id = $createResponse->toArray()['id'];

        $client->request('DELETE', '/api/reviews/'.$id, ['auth_bearer' => $token]);
        self::assertResponseStatusCodeSame(204);

        $pairBefore = $this->reloadPair($em, $ps);
        $aggregateBefore = [$pairBefore->getReviewCount(), $pairBefore->getSumScoreGlobal()];

        $client->request('PUT', '/api/reviews/'.$id, [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => $this->reviewBody($ps, 2),
        ]);
        self::assertResponseStatusCodeSame(404);

        $pairAfter = $this->reloadPair($em, $ps);
        self::assertSame($aggregateBefore, [$pairAfter->getReviewCount(), $pairAfter->getSumScoreGlobal()]);
    }

    public function testPutByOwnerAppliesScoreDeltaAndBumpsUpdatedAt(): void
    {
        $client = self::createClient();
        $client->disableReboot(); // mismo contenedor/EM en todas las peticiones de este test
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $ps = $this->persistProfessorSubject($em, 'uni-put-owner.example');
        $em->flush();
        $token = $this->jwtFor($client, $em, $hasher, 'put-owner@uni.example', university: $ps->getSubject()->getDegree()->getUniversity());

        $createResponse = $client->request('POST', '/api/reviews', [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => $this->reviewBody($ps, 6),
        ]);
        $id = $createResponse->toArray()['id'];

        $client->request('PUT', '/api/reviews/'.$id, [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => $this->reviewBody($ps, 10),
        ]);
        self::assertResponseIsSuccessful();

        $pair = $this->reloadPair($em, $ps);
        self::assertSame(1, $pair->getReviewCount());
        self::assertSame(10, $pair->getSumScoreGlobal());
    }

    public function testAnonymousCannotWriteReviews(): void
    {
        $client = self::createClient();
        $client->disableReboot(); // mismo contenedor/EM en todas las peticiones de este test
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);

        $ps = $this->persistProfessorSubject($em, 'uni-anon-write.example');
        $em->flush();

        $client->request('POST', '/api/reviews', [
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => $this->reviewBody($ps),
        ]);
        self::assertResponseStatusCodeSame(401);
    }

    public function testOtherUserCannotEditOrDeleteSomeoneElsesReview(): void
    {
        $client = self::createClient();
        $client->disableReboot(); // mismo contenedor/EM en todas las peticiones de este test
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $ps = $this->persistProfessorSubject($em, 'uni-other-user.example');
        $em->flush();
        $ownerToken = $this->jwtFor($client, $em, $hasher, 'owner@uni.example', university: $ps->getSubject()->getDegree()->getUniversity());

        $createResponse = $client->request('POST', '/api/reviews', [
            'auth_bearer' => $ownerToken,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => $this->reviewBody($ps),
        ]);
        $id = $createResponse->toArray()['id'];

        $otherToken = $this->jwtFor($client, $em, $hasher, 'intruder@uni.example');

        $client->request('PUT', '/api/reviews/'.$id, [
            'auth_bearer' => $otherToken,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => $this->reviewBody($ps, 1),
        ]);
        self::assertResponseStatusCodeSame(403);

        $client->request('DELETE', '/api/reviews/'.$id, ['auth_bearer' => $otherToken]);
        self::assertResponseStatusCodeSame(403);
    }
}
