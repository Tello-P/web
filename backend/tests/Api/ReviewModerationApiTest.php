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
use App\Enum\ReviewStatus;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Sprint 4 (I4.2): POST /reviews/{id}/moderate, hide/restore restringido a
 * ROLE_ADMIN. Cubre en particular que restore encuentra una Review Hidden
 * con normalidad (SoftDeleteFilter solo excluye deleted_at, nunca status —
 * ver su comentario) y que la respuesta del propio endpoint nunca depende
 * de la visibilidad pública (findVisibleById), solo del lookup directo.
 */
final class ReviewModerationApiTest extends ApiTestCase
{
    use AuthenticatesUser;

    protected static ?bool $alwaysBootKernel = true;

    private function persistReview(EntityManagerInterface $em, string $domain, string $authorEmail, ProfessorStatus $professorStatus = ProfessorStatus::Published): Review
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
        $professor->setFullName('Profesor de Pruebas')->setStatus($professorStatus);
        $em->persist($professor);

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

    private function moderate(Client $client, string $id, string $action, string $token): ResponseInterface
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

    public function testHideDecrementsAggregateAndHidesFromPublicReads(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $review = $this->persistReview($em, 'uni-moderate-hide.example', 'author-moderate-hide@uni.example');
        $professor = $review->getProfessorSubject()->getProfessor();
        $professor->addReviewScore($review->getScoreGlobal());
        $em->flush();

        $adminToken = $this->jwtFor($client, $em, $hasher, 'admin-moderate-hide@uni.example', ['ROLE_ADMIN']);

        $response = $this->moderate($client, (string) $review->getId(), 'hide', $adminToken);
        self::assertResponseIsSuccessful();
        // La respuesta del propio POST /moderate trae el cuerpo esperado:
        // se construye mapeando el objeto ya en memoria
        // (ReviewOutputProvider::map), no a través de findVisibleById.
        self::assertSame((string) $review->getId(), $response->toArray()['id']);

        $em->clear();
        $reloadedProfessor = $this->reloadProfessor($em, $professor);
        self::assertSame(0, $reloadedProfessor->getReviewCount());
        self::assertSame(0, $reloadedProfessor->getSumScoreGlobal());

        $client->request('GET', '/api/reviews/'.$review->getId(), ['headers' => ['Accept' => 'application/ld+json']]);
        self::assertResponseStatusCodeSame(404);

        $listResponse = $client->request('GET', '/api/reviews', ['headers' => ['Accept' => 'application/ld+json']]);
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString((string) $review->getId(), $listResponse->getContent());
    }

    public function testRestoreFindsAHiddenReviewAndRepublishesIt(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $review = $this->persistReview($em, 'uni-moderate-restore.example', 'author-moderate-restore@uni.example');
        $professor = $review->getProfessorSubject()->getProfessor();
        $professor->addReviewScore($review->getScoreGlobal());
        $em->flush();

        $adminToken = $this->jwtFor($client, $em, $hasher, 'admin-moderate-restore@uni.example', ['ROLE_ADMIN']);

        $this->moderate($client, (string) $review->getId(), 'hide', $adminToken);
        self::assertResponseIsSuccessful();

        // Regresión directa del bug del filtro: sin deshabilitar soft_delete
        // para su propio lookup, ReviewModerationProcessor jamás encontraría
        // esta Review (ya Hidden) y restore devolvería 404 en vez de éxito.
        $response = $this->moderate($client, (string) $review->getId(), 'restore', $adminToken);
        self::assertResponseIsSuccessful();
        self::assertSame((string) $review->getId(), $response->toArray()['id']);

        $em->clear();
        $reloadedProfessor = $this->reloadProfessor($em, $professor);
        self::assertSame(1, $reloadedProfessor->getReviewCount());
        self::assertSame(8, $reloadedProfessor->getSumScoreGlobal());

        $client->request('GET', '/api/reviews/'.$review->getId(), ['headers' => ['Accept' => 'application/ld+json']]);
        self::assertResponseIsSuccessful();
    }

    public function testHideTwiceReturns409AndRestoreOnPublishedReturns409(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $review = $this->persistReview($em, 'uni-moderate-conflict.example', 'author-moderate-conflict@uni.example');
        $em->flush();

        $adminToken = $this->jwtFor($client, $em, $hasher, 'admin-moderate-conflict@uni.example', ['ROLE_ADMIN']);

        $this->moderate($client, (string) $review->getId(), 'restore', $adminToken);
        self::assertResponseStatusCodeSame(409);

        $this->moderate($client, (string) $review->getId(), 'hide', $adminToken);
        self::assertResponseIsSuccessful();

        $this->moderate($client, (string) $review->getId(), 'hide', $adminToken);
        self::assertResponseStatusCodeSame(409);
    }

    public function testCannotModerateASoftDeletedReview(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $review = $this->persistReview($em, 'uni-moderate-deleted.example', 'author-moderate-deleted@uni.example');
        $review->setDeletedAt(new \DateTime());
        $em->flush();

        $adminToken = $this->jwtFor($client, $em, $hasher, 'admin-moderate-deleted@uni.example', ['ROLE_ADMIN']);

        // SoftDeleteFilter (solo deleted_at) excluye la fila de find() igual
        // que para cualquier otra operación de escritura sobre Review — 404,
        // mismo comportamiento que ReviewProcessor::loadEditable, no un 409
        // especial.
        $this->moderate($client, (string) $review->getId(), 'hide', $adminToken);
        self::assertResponseStatusCodeSame(404);
    }

    public function testModerateOnReviewOfNonPublishedProfessorStillSucceedsButStaysHiddenFromPublicGet(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $review = $this->persistReview($em, 'uni-moderate-pending-prof.example', 'author-moderate-pending-prof@uni.example', ProfessorStatus::Pending);
        $em->flush();

        $adminToken = $this->jwtFor($client, $em, $hasher, 'admin-moderate-pending-prof@uni.example', ['ROLE_ADMIN']);

        // El body del propio POST /moderate trae la Review (200), aunque su
        // Professor sigue Pending: actúa sobre el objeto real, no sobre la
        // vista pública (divergencia intencional, ver ReviewModerationProcessor).
        $response = $this->moderate($client, (string) $review->getId(), 'hide', $adminToken);
        self::assertResponseIsSuccessful();
        self::assertSame((string) $review->getId(), $response->toArray()['id']);

        $client->request('GET', '/api/reviews/'.$review->getId(), ['headers' => ['Accept' => 'application/ld+json']]);
        self::assertResponseStatusCodeSame(404);
    }

    public function testRoleUserCannotModerate(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $review = $this->persistReview($em, 'uni-moderate-roleuser.example', 'author-moderate-roleuser@uni.example');
        $em->flush();

        $token = $this->jwtFor($client, $em, $hasher, 'plain-moderate-roleuser@uni.example');
        $this->moderate($client, (string) $review->getId(), 'hide', $token);
        self::assertResponseStatusCodeSame(403);
    }

    public function testAnonymousCannotModerate(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);

        $review = $this->persistReview($em, 'uni-moderate-anon.example', 'author-moderate-anon@uni.example');
        $em->flush();

        $client->request('POST', '/api/reviews/'.$review->getId().'/moderate', [
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode(['action' => 'hide'], \JSON_THROW_ON_ERROR),
        ]);
        self::assertResponseStatusCodeSame(401);
    }
}
