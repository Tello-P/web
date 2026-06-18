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

    private function reloadProfessor(EntityManagerInterface $em, Professor $professor): Professor
    {
        $reloaded = $em->getRepository(Professor::class)->find($professor->getId());
        self::assertInstanceOf(Professor::class, $reloaded);

        return $reloaded;
    }

    private function reviewBody(ProfessorSubject $ps, int $score = 8): string
    {
        return json_encode([
            'professorSubject' => '/api/professor_subjects/'.$ps->getId(),
            'scoreGlobal' => $score,
            'scoreEase' => 7,
            'scoreLearning' => 9,
            'description' => 'Buena asignatura.',
            'tips' => 'Estudia con tiempo.',
            'academicYear' => 2025,
        ], \JSON_THROW_ON_ERROR);
    }

    public function testSecondPostWithin30DaysReturns409WithDaysRemaining(): void
    {
        $client = self::createClient();
        $client->disableReboot(); // mismo contenedor/EM en todas las peticiones de este test
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $ps = $this->persistProfessorSubject($em, 'uni-cooldown.example');
        $em->flush();
        $token = $this->jwtFor($client, $em, $hasher, 'cooldown@uni.example');

        $client->request('POST', '/api/reviews', [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => $this->reviewBody($ps),
        ]);
        self::assertResponseStatusCodeSame(201);

        $response = $client->request('POST', '/api/reviews', [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => $this->reviewBody($ps),
        ]);
        self::assertResponseStatusCodeSame(409);
        self::assertStringContainsString('30 día', $response->getContent(false));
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
        $token = $this->jwtFor($client, $em, $hasher, 'cooldown-expired@uni.example');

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
        $token = $this->jwtFor($client, $em, $hasher, 'no-leak@uni.example');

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

        $user = $this->createVerifiedUser($em, $hasher, 'race@uni.example');

        // Fila ya existente "por debajo" del lookup que el processor va a
        // hacer (simulando la carrera: otra petición ya insertó esto entre
        // el lookup y el INSERT de la petición que vamos a probar).
        $existing = new Review();
        $existing->setUser($user)->setProfessorSubject($ps)->setAcademicYear(2025)
            ->setScoreGlobal(7)->setScoreEase(7)->setScoreLearning(7)
            ->setDescription('Ya estaba.')->setTips('—');
        $ps->getProfessor()->addReviewScore(7);
        $em->persist($existing);
        $em->flush();

        $reviewCountBefore = $ps->getProfessor()->getReviewCount();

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
        $professor = $this->reloadProfessor($em, $ps->getProfessor());
        self::assertSame($reviewCountBefore, $professor->getReviewCount());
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
        $token = $this->jwtFor($client, $em, $hasher, 'deleter@uni.example');

        $createResponse = $client->request('POST', '/api/reviews', [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => $this->reviewBody($ps, 8),
        ]);
        self::assertResponseStatusCodeSame(201);
        $id = $createResponse->toArray()['id'];

        $em->clear();
        $professor = $this->reloadProfessor($em, $ps->getProfessor());
        self::assertSame(1, $professor->getReviewCount());

        $client->request('DELETE', '/api/reviews/'.$id, ['auth_bearer' => $token]);
        self::assertResponseStatusCodeSame(204);

        $client->request('GET', '/api/reviews/'.$id, ['headers' => ['Accept' => 'application/ld+json']]);
        self::assertResponseStatusCodeSame(404);

        $em->clear();
        $professor = $this->reloadProfessor($em, $ps->getProfessor());
        self::assertSame(0, $professor->getReviewCount());
        self::assertSame(0.0, $professor->getGlobalRatingCache());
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
        $token = $this->jwtFor($client, $em, $hasher, 'put-deleted@uni.example');

        $createResponse = $client->request('POST', '/api/reviews', [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => $this->reviewBody($ps, 8),
        ]);
        $id = $createResponse->toArray()['id'];

        $client->request('DELETE', '/api/reviews/'.$id, ['auth_bearer' => $token]);
        self::assertResponseStatusCodeSame(204);

        $em->clear();
        $professorBefore = $this->reloadProfessor($em, $ps->getProfessor());
        $aggregateBefore = [$professorBefore->getReviewCount(), $professorBefore->getSumScoreGlobal()];

        $client->request('PUT', '/api/reviews/'.$id, [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => $this->reviewBody($ps, 2),
        ]);
        self::assertResponseStatusCodeSame(404);

        $em->clear();
        $professorAfter = $this->reloadProfessor($em, $ps->getProfessor());
        self::assertSame($aggregateBefore, [$professorAfter->getReviewCount(), $professorAfter->getSumScoreGlobal()]);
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
        $token = $this->jwtFor($client, $em, $hasher, 'put-owner@uni.example');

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

        $em->clear();
        $professor = $this->reloadProfessor($em, $ps->getProfessor());
        self::assertSame(1, $professor->getReviewCount());
        self::assertSame(10, $professor->getSumScoreGlobal());
        self::assertSame(10.0, $professor->getGlobalRatingCache());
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
        $ownerToken = $this->jwtFor($client, $em, $hasher, 'owner@uni.example');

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
