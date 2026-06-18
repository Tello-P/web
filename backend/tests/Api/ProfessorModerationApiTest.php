<?php

namespace App\Tests\Api;

use ApiPlatform\Symfony\Bundle\Test\ApiTestCase;
use ApiPlatform\Symfony\Bundle\Test\Client;
use App\Entity\Degree;
use App\Entity\Professor;
use App\Entity\ProfessorSubject;
use App\Entity\Review;
use App\Entity\Subject;
use App\Entity\University;
use App\Entity\User;
use App\Enum\ProfessorStatus;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Sprint 4 (I4.4): POST /professors/{id}/moderate (approve/reject/hide/
 * restore, ROLE_ADMIN), visibilidad encadenada de las Reviews de un
 * Professor (calculada en lectura, no cascada de escritura — ver
 * ReviewRepository::findAllVisible/findVisibleById), y restricción del
 * listado público de Professor a status=Published (ProfessorVisibilityExtension).
 */
final class ProfessorModerationApiTest extends ApiTestCase
{
    use AuthenticatesUser;

    protected static ?bool $alwaysBootKernel = true;

    private function persistProfessor(EntityManagerInterface $em, ProfessorStatus $status = ProfessorStatus::Pending): Professor
    {
        $professor = new Professor();
        $professor->setFullName('Profesor de Pruebas')->setStatus($status);
        $em->persist($professor);

        return $professor;
    }

    private function persistReviewFor(EntityManagerInterface $em, Professor $professor, string $domain, string $authorEmail): Review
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

        $ps = new ProfessorSubject();
        $ps->setProfessor($professor)->setSubject($subject);
        $em->persist($ps);

        $author = new User();
        $author->setEmail($authorEmail)->setUsername(str_replace(['@', '.'], '-', $authorEmail))->setPassword('irrelevant-hash');
        $em->persist($author);

        $review = new Review();
        $review->setUser($author)->setProfessorSubject($ps)->setAcademicYear(2025)
            ->setScoreGlobal(8)->setScoreEase(7)->setScoreLearning(9)
            ->setDescription('Buena asignatura.')->setTips('Estudia con tiempo.');
        $em->persist($review);

        return $review;
    }

    private function moderateReview(Client $client, string $id, string $action, string $token): ResponseInterface
    {
        return $client->request('POST', '/api/reviews/'.$id.'/moderate', [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode(['action' => $action], \JSON_THROW_ON_ERROR),
        ]);
    }

    private function reloadProfessor(EntityManagerInterface $em, Professor $professor): Professor
    {
        $reloaded = $em->getRepository(Professor::class)->find($professor->getId());
        self::assertInstanceOf(Professor::class, $reloaded);

        return $reloaded;
    }

    private function moderate(Client $client, string $id, string $action, string $token): ResponseInterface
    {
        return $client->request('POST', '/api/professors/'.$id.'/moderate', [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode(['action' => $action], \JSON_THROW_ON_ERROR),
        ]);
    }

    public function testApproveAndRejectTransitionsFromPending(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $approved = $this->persistProfessor($em);
        $rejected = $this->persistProfessor($em);
        $em->flush();

        $adminToken = $this->jwtFor($client, $em, $hasher, 'admin-approve-reject@uni.example', ['ROLE_ADMIN']);

        $response = $this->moderate($client, (string) $approved->getId(), 'approve', $adminToken);
        self::assertResponseIsSuccessful();
        self::assertSame('published', $response->toArray()['status']);

        $response = $this->moderate($client, (string) $rejected->getId(), 'reject', $adminToken);
        self::assertResponseIsSuccessful();
        self::assertSame('rejected', $response->toArray()['status']);
    }

    public function testHideAndRestoreTransitionsFromPublished(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $professor = $this->persistProfessor($em, ProfessorStatus::Published);
        $em->flush();

        $adminToken = $this->jwtFor($client, $em, $hasher, 'admin-hide-restore@uni.example', ['ROLE_ADMIN']);

        $response = $this->moderate($client, (string) $professor->getId(), 'hide', $adminToken);
        self::assertResponseIsSuccessful();
        self::assertSame('hidden', $response->toArray()['status']);

        $response = $this->moderate($client, (string) $professor->getId(), 'restore', $adminToken);
        self::assertResponseIsSuccessful();
        self::assertSame('published', $response->toArray()['status']);
    }

    public function testInvalidTransitionsReturn409(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $professor = $this->persistProfessor($em);
        $em->flush();

        $adminToken = $this->jwtFor($client, $em, $hasher, 'admin-invalid-transition@uni.example', ['ROLE_ADMIN']);

        // hide solo es válido desde Published, no desde Pending.
        $this->moderate($client, (string) $professor->getId(), 'hide', $adminToken);
        self::assertResponseStatusCodeSame(409);

        // approve solo es válido desde Pending.
        $this->moderate($client, (string) $professor->getId(), 'approve', $adminToken);
        self::assertResponseIsSuccessful();
        $this->moderate($client, (string) $professor->getId(), 'approve', $adminToken);
        self::assertResponseStatusCodeSame(409);
    }

    public function testRoleUserCannotModerateAndAnonymousCannotModerate(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $professor = $this->persistProfessor($em);
        $em->flush();

        $token = $this->jwtFor($client, $em, $hasher, 'plain-moderate-professor@uni.example');
        $this->moderate($client, (string) $professor->getId(), 'approve', $token);
        self::assertResponseStatusCodeSame(403);

        $client->request('POST', '/api/professors/'.$professor->getId().'/moderate', [
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode(['action' => 'approve'], \JSON_THROW_ON_ERROR),
        ]);
        self::assertResponseStatusCodeSame(401);
    }

    public function testReviewVisibilityIsChainedToProfessorStatusWithoutTouchingTheReview(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $professor = $this->persistProfessor($em, ProfessorStatus::Published);
        $review = $this->persistReviewFor($em, $professor, 'uni-chained-visibility.example', 'author-chained-visibility@uni.example');
        $em->flush();

        $client->request('GET', '/api/reviews/'.$review->getId(), ['headers' => ['Accept' => 'application/ld+json']]);
        self::assertResponseIsSuccessful();

        $adminToken = $this->jwtFor($client, $em, $hasher, 'admin-chained-visibility@uni.example', ['ROLE_ADMIN']);

        $this->moderate($client, (string) $professor->getId(), 'hide', $adminToken);
        self::assertResponseIsSuccessful();

        // La Review en sí sigue Published — nadie la tocó. Solo deja de ser
        // visible porque su Professor ya no lo es.
        $client->request('GET', '/api/reviews/'.$review->getId(), ['headers' => ['Accept' => 'application/ld+json']]);
        self::assertResponseStatusCodeSame(404);

        $this->moderate($client, (string) $professor->getId(), 'restore', $adminToken);
        self::assertResponseIsSuccessful();

        $client->request('GET', '/api/reviews/'.$review->getId(), ['headers' => ['Accept' => 'application/ld+json']]);
        self::assertResponseIsSuccessful();
    }

    public function testNonPublishedProfessorNeverAppearsInPublicCollectionButAdminSeesIt(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $pending = $this->persistProfessor($em);
        $pending->setFullName('Profesor Pendiente De Listado');
        $em->flush();

        $response = $client->request('GET', '/api/professors', ['headers' => ['Accept' => 'application/ld+json']]);
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('Profesor Pendiente De Listado', $response->getContent());

        $userToken = $this->jwtFor($client, $em, $hasher, 'plain-professor-listing@uni.example');
        $response = $client->request('GET', '/api/professors', ['auth_bearer' => $userToken, 'headers' => ['Accept' => 'application/ld+json']]);
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('Profesor Pendiente De Listado', $response->getContent());

        $adminToken = $this->jwtFor($client, $em, $hasher, 'admin-professor-listing@uni.example', ['ROLE_ADMIN']);
        $response = $client->request('GET', '/api/professors', ['auth_bearer' => $adminToken, 'headers' => ['Accept' => 'application/ld+json']]);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Profesor Pendiente De Listado', $response->getContent());
    }

    public function testCooldownStillTriggersForAReviewOnAPendingProfessor(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $professor = $this->persistProfessor($em);

        $university = new University();
        $university->setName('Universidad de Pruebas')->setAcronym('UDP')->setEmailDomain('uni-cooldown-pending-prof.example');
        $em->persist($university);

        $degree = new Degree();
        $degree->setName('Grado de Pruebas')->setUniversity($university);
        $em->persist($degree);

        $subject = new Subject();
        $subject->setName('Asignatura de Pruebas')->setYear(1)->setDegree($degree);
        $em->persist($subject);

        $ps = new ProfessorSubject();
        $ps->setProfessor($professor)->setSubject($subject);
        $em->persist($ps);
        $em->flush();

        $token = $this->jwtFor($client, $em, $hasher, 'cooldown-pending-prof@uni.example');

        $body = json_encode([
            'professorSubject' => '/api/professor_subjects/'.$ps->getId(),
            'scoreGlobal' => 8, 'scoreEase' => 7, 'scoreLearning' => 9,
            'description' => 'Buena asignatura.', 'tips' => 'Estudia con tiempo.', 'academicYear' => 2025,
        ], \JSON_THROW_ON_ERROR);

        $client->request('POST', '/api/reviews', [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => $body,
        ]);
        self::assertResponseStatusCodeSame(201);

        // El Professor sigue Pending: el guard del cooldown (findOneForPair)
        // no debe pasar por la visibilidad encadenada, o esta segunda
        // petición "no vería" la Review existente y crearía una segunda.
        $response = $client->request('POST', '/api/reviews', [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => $body,
        ]);
        self::assertResponseStatusCodeSame(409);
        self::assertStringContainsString('30 día', $response->getContent(false));
    }

    public function testHideThenAuthorSoftDeleteDoesNotDoubleDecrementAggregate(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $professor = $this->persistProfessor($em, ProfessorStatus::Published);

        $university = new University();
        $university->setName('Universidad de Pruebas')->setAcronym('UDP')->setEmailDomain('uni-double-decrement.example');
        $em->persist($university);

        $degree = new Degree();
        $degree->setName('Grado de Pruebas')->setUniversity($university);
        $em->persist($degree);

        $subject = new Subject();
        $subject->setName('Asignatura de Pruebas')->setYear(1)->setDegree($degree);
        $em->persist($subject);

        $ps = new ProfessorSubject();
        $ps->setProfessor($professor)->setSubject($subject);
        $em->persist($ps);
        $em->flush();

        $token = $this->jwtFor($client, $em, $hasher, 'double-decrement-author@uni.example');

        $createResponse = $client->request('POST', '/api/reviews', [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode([
                'professorSubject' => '/api/professor_subjects/'.$ps->getId(),
                'scoreGlobal' => 8, 'scoreEase' => 7, 'scoreLearning' => 9,
                'description' => 'Buena asignatura.', 'tips' => 'Estudia con tiempo.', 'academicYear' => 2025,
            ], \JSON_THROW_ON_ERROR),
        ]);
        self::assertResponseStatusCodeSame(201);
        $id = $createResponse->toArray()['id'];

        $em->clear();
        $professor = $this->reloadProfessor($em, $professor);
        self::assertSame(1, $professor->getReviewCount());
        self::assertSame(8, $professor->getSumScoreGlobal());

        $adminToken = $this->jwtFor($client, $em, $hasher, 'admin-double-decrement@uni.example', ['ROLE_ADMIN']);
        $this->moderateReview($client, $id, 'hide', $adminToken);
        self::assertResponseIsSuccessful();

        $em->clear();
        $professor = $this->reloadProfessor($em, $professor);
        self::assertSame(0, $professor->getReviewCount());
        self::assertSame(0, $professor->getSumScoreGlobal());

        $client->request('DELETE', '/api/reviews/'.$id, ['auth_bearer' => $token]);
        self::assertResponseStatusCodeSame(204);

        $em->clear();
        $professor = $this->reloadProfessor($em, $professor);
        // Si ReviewDeleteProcessor no comprobase el status, esto sería -1 /
        // -8: el doble descuento que este test existe para atrapar.
        self::assertSame(0, $professor->getReviewCount());
        self::assertSame(0, $professor->getSumScoreGlobal());
    }
}
