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
use App\Service\AcademicYear;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * El agregado de Professor se mantiene con sumas y restas incrementales
 * desde los processors, así que cada camino que retira una reseña de la
 * media es una oportunidad de restarla dos veces. Estos tests cubren la
 * combinación que estaba rota: banear al autor (que excluye sus reseñas del
 * agregado pero las deja en estado Published) y después ocultarlas o
 * borrarlas como admin.
 */
final class AggregateIntegrityApiTest extends ApiTestCase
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
        $professor->setFullName('Profesor de Pruebas')->setStatus(ProfessorStatus::Published);
        $em->persist($professor);

        $professorSubject = new ProfessorSubject();
        $professorSubject->setProfessor($professor)->setSubject($subject);
        $em->persist($professorSubject);

        return $professorSubject;
    }

    private function persistReview(EntityManagerInterface $em, User $author, ProfessorSubject $ps, int $score): Review
    {
        $review = new Review();
        $review->setUser($author)->setProfessorSubject($ps)
            ->setScoreGlobal($score)->setScoreDifficulty(5)->setScoreWorkload(5)->setAcademicYear(2025);
        $ps->addReviewScore($score);
        $em->persist($review);

        return $review;
    }

    public function testHidingAReviewOfABannedUserDoesNotSubtractTwice(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $ps = $this->persistProfessorSubject($em, 'uni-agg-hide.example');
        $author = $this->createVerifiedUser($em, $hasher, 'agg-hide-author@uni.example');
        $review = $this->persistReview($em, $author, $ps, 8);
        $em->flush();

        $pairId = $ps->getId();
        $adminToken = $this->jwtFor($client, $em, $hasher, 'agg-hide-admin@uni.example', ['ROLE_ADMIN']);

        // 1. Banear al autor: su reseña sale del agregado y queda excluida.
        $client->request('POST', '/api/users/'.$author->getId().'/ban', [
            'auth_bearer' => $adminToken,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode(['action' => 'ban'], \JSON_THROW_ON_ERROR),
        ]);
        self::assertResponseIsSuccessful();

        // 2. Ocultarla después: ya no contaba, así que no debe restar otra vez.
        $client->request('POST', '/api/reviews/'.$review->getId().'/moderate', [
            'auth_bearer' => $adminToken,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode(['action' => 'hide'], \JSON_THROW_ON_ERROR),
        ]);
        self::assertResponseIsSuccessful();

        $this->assertAggregate($em, $pairId, 0, 0);
    }

    public function testUnbanDoesNotRestoreAReviewHiddenWhileBanned(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $ps = $this->persistProfessorSubject($em, 'uni-agg-unban.example');
        $author = $this->createVerifiedUser($em, $hasher, 'agg-unban-author@uni.example');
        $review = $this->persistReview($em, $author, $ps, 9);
        $em->flush();

        $pairId = $ps->getId();
        $adminToken = $this->jwtFor($client, $em, $hasher, 'agg-unban-admin@uni.example', ['ROLE_ADMIN']);

        foreach ([['action' => 'ban', 'path' => '/api/users/'.$author->getId().'/ban']] as $step) {
            $client->request('POST', $step['path'], [
                'auth_bearer' => $adminToken,
                'headers' => ['Content-Type' => 'application/ld+json'],
                'body' => json_encode(['action' => $step['action']], \JSON_THROW_ON_ERROR),
            ]);
            self::assertResponseIsSuccessful();
        }

        $client->request('POST', '/api/reviews/'.$review->getId().'/moderate', [
            'auth_bearer' => $adminToken,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode(['action' => 'hide'], \JSON_THROW_ON_ERROR),
        ]);
        self::assertResponseIsSuccessful();

        $client->request('POST', '/api/users/'.$author->getId().'/ban', [
            'auth_bearer' => $adminToken,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode(['action' => 'unban'], \JSON_THROW_ON_ERROR),
        ]);
        self::assertResponseIsSuccessful();

        $this->assertAggregate($em, $pairId, 0, 0);
    }

    public function testEditingAHiddenReviewDoesNotMoveTheAggregateUntilRestored(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $ps = $this->persistProfessorSubject($em, 'uni-agg-edit.example');
        $em->flush();
        $pairId = $ps->getId();
        $author = $this->jwtFor($client, $em, $hasher, 'agg-edit-author@uni.example', university: $ps->getSubject()->getDegree()->getUniversity());
        $admin = $this->jwtFor($client, $em, $hasher, 'agg-edit-admin@uni.example', ['ROLE_ADMIN']);

        $reviewId = $this->postReview($client, $author, $ps, 8);
        $this->send($client, 'POST', '/api/reviews/'.$reviewId.'/moderate', $admin, ['action' => 'hide']);
        self::assertResponseIsSuccessful();

        $this->send($client, 'PUT', '/api/reviews/'.$reviewId, $author, $this->reviewPayload($ps, 1));
        self::assertResponseIsSuccessful();
        $this->assertAggregate($em, $pairId, 0, 0);

        $this->send($client, 'POST', '/api/reviews/'.$reviewId.'/moderate', $admin, ['action' => 'restore']);
        self::assertResponseIsSuccessful();
        $this->assertAggregate($em, $pairId, 1, 1);
    }

    public function testAuthorCanReviewAgainAfterDeleting(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $ps = $this->persistProfessorSubject($em, 'uni-agg-again.example');
        $em->flush();
        $pairId = $ps->getId();
        $author = $this->jwtFor($client, $em, $hasher, 'agg-again@uni.example', university: $ps->getSubject()->getDegree()->getUniversity());

        foreach ([8, 7] as $score) {
            $reviewId = $this->postReview($client, $author, $ps, $score);
            $this->send($client, 'DELETE', '/api/reviews/'.$reviewId, $author);
            self::assertResponseStatusCodeSame(204);
        }

        $this->postReview($client, $author, $ps, 6);
        $this->assertAggregate($em, $pairId, 1, 6);
    }

    public function testDeletingAHiddenReviewDoesNotAllowRepublishing(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $ps = $this->persistProfessorSubject($em, 'uni-agg-evade.example');
        $em->flush();
        $pairId = $ps->getId();
        $author = $this->jwtFor($client, $em, $hasher, 'agg-evade-author@uni.example', university: $ps->getSubject()->getDegree()->getUniversity());
        $admin = $this->jwtFor($client, $em, $hasher, 'agg-evade-admin@uni.example', ['ROLE_ADMIN']);

        $reviewId = $this->postReview($client, $author, $ps, 1);
        $this->send($client, 'POST', '/api/reviews/'.$reviewId.'/moderate', $admin, ['action' => 'hide']);
        self::assertResponseIsSuccessful();
        $this->send($client, 'DELETE', '/api/reviews/'.$reviewId, $author);
        self::assertResponseStatusCodeSame(204);

        $this->send($client, 'POST', '/api/reviews', $author, $this->reviewPayload($ps, 1));
        self::assertResponseStatusCodeSame(409);
        $this->assertAggregate($em, $pairId, 0, 0);
    }

    /**
     * @param array<string, mixed>|null $body
     */
    private function send(Client $client, string $method, string $url, string $token, ?array $body = null): ResponseInterface
    {
        $options = ['auth_bearer' => $token, 'headers' => ['Content-Type' => 'application/ld+json']];
        if (null !== $body) {
            $options['body'] = json_encode($body, \JSON_THROW_ON_ERROR);
        }

        return $client->request($method, $url, $options);
    }

    /**
     * @return array<string, mixed>
     */
    private function reviewPayload(ProfessorSubject $ps, int $score): array
    {
        return [
            'professorSubject' => '/api/professor_subjects/'.$ps->getId(),
            'scoreGlobal' => $score,
            'scoreDifficulty' => 5,
            'scoreWorkload' => 5,
            'academicYear' => AcademicYear::current(), 'attested' => true,
        ];
    }

    private function postReview(Client $client, string $token, ProfessorSubject $ps, int $score): string
    {
        $response = $this->send($client, 'POST', '/api/reviews', $token, $this->reviewPayload($ps, $score));
        self::assertResponseStatusCodeSame(201);

        /** @var array{id: string} $data */
        $data = $response->toArray();

        return $data['id'];
    }

    private function assertAggregate(EntityManagerInterface $em, Uuid $pairId, int $count, int $sum): void
    {
        $em->clear();
        $pair = $em->find(ProfessorSubject::class, $pairId);
        self::assertInstanceOf(ProfessorSubject::class, $pair);
        self::assertSame($count, $pair->getReviewCount());
        self::assertSame($sum, $pair->getSumScoreGlobal());
    }

    public function testRestoringAHiddenReviewOfABannedUserDoesNotCountUntilUnbanned(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $ps = $this->persistProfessorSubject($em, 'uni-agg-restore.example');
        $author = $this->createVerifiedUser($em, $hasher, 'agg-restore-author@uni.example');
        $review = $this->persistReview($em, $author, $ps, 9);
        $em->flush();
        $admin = $this->jwtFor($client, $em, $hasher, 'agg-restore-admin@uni.example', ['ROLE_ADMIN']);

        $this->send($client, 'POST', '/api/reviews/'.$review->getId().'/moderate', $admin, ['action' => 'hide']);
        $this->send($client, 'POST', '/api/users/'.$author->getId().'/ban', $admin, ['action' => 'ban']);
        $this->send($client, 'POST', '/api/reviews/'.$review->getId().'/moderate', $admin, ['action' => 'restore']);
        self::assertResponseIsSuccessful();
        $this->assertAggregate($em, $ps->getId(), 0, 0);

        $this->send($client, 'POST', '/api/users/'.$author->getId().'/ban', $admin, ['action' => 'unban']);
        self::assertResponseIsSuccessful();
        $this->assertAggregate($em, $ps->getId(), 1, 9);
    }
}
