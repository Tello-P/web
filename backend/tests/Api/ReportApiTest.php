<?php

namespace App\Tests\Api;

use ApiPlatform\Symfony\Bundle\Test\ApiTestCase;
use App\Entity\Degree;
use App\Entity\Professor;
use App\Entity\ProfessorSubject;
use App\Entity\Report;
use App\Entity\Review;
use App\Entity\Subject;
use App\Entity\University;
use App\Enum\ProfessorStatus;
use App\Enum\ReportStatus;
use App\Enum\ReviewStatus;
use App\Repository\ProfessorRepository;
use App\Repository\ReportRepository;
use App\Repository\ReviewRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Sprint 5 (I5.1): denuncias con cuenta, cola de moderación y baneo. Cubre
 * exactamente-una-FK, reasonOtherText condicional, anti-duplicado pendiente,
 * idempotencia de resolución y consistencia de agregado al banear/desbanear.
 * Las denuncias sin cuenta y el aviso público, en PublicReportApiTest.
 */
final class ReportApiTest extends ApiTestCase
{
    use AuthenticatesUser;

    protected static ?bool $alwaysBootKernel = true;

    private function persistProfessorSubject(EntityManagerInterface $em, string $domain): ProfessorSubject
    {
        $university = new University();
        $university->setName('Universidad de Pruebas')->setAcronym('UDP');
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

    public function testReportWithBothTargetsReturns422(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $ps = $this->persistProfessorSubject($em, 'uni-report-both.example');
        $em->flush();
        $token = $this->jwtFor($client, $em, $hasher, 'report-both@uni.example');

        $client->request('POST', '/api/reports', [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode([
                'review' => '/api/reviews/00000000-0000-0000-0000-000000000000',
                'professor' => '/api/professors/'.$ps->getProfessor()->getId(),
                'reason' => 'wrong_data',
            ], \JSON_THROW_ON_ERROR),
        ]);

        self::assertResponseStatusCodeSame(422);
    }

    public function testReportWithoutAnyTargetReturns422(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $token = $this->jwtFor($client, $em, $hasher, 'report-none@uni.example');

        $client->request('POST', '/api/reports', [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode(['reason' => 'wrong_data'], \JSON_THROW_ON_ERROR),
        ]);

        self::assertResponseStatusCodeSame(422);
    }

    public function testReportReasonOtherWithoutTextReturns422(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $ps = $this->persistProfessorSubject($em, 'uni-report-otro.example');
        $em->flush();
        $token = $this->jwtFor($client, $em, $hasher, 'report-otro@uni.example');

        $client->request('POST', '/api/reports', [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode([
                'professor' => '/api/professors/'.$ps->getProfessor()->getId(),
                'reason' => 'other',
            ], \JSON_THROW_ON_ERROR),
        ]);

        self::assertResponseStatusCodeSame(422);
    }

    public function testSecondPendingReportOnSameContentBySameReporterReturns409(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $ps = $this->persistProfessorSubject($em, 'uni-report-dup.example');
        $em->flush();
        $token = $this->jwtFor($client, $em, $hasher, 'report-dup@uni.example');

        $body = json_encode([
            'professor' => '/api/professors/'.$ps->getProfessor()->getId(),
            'reason' => 'wrong_data',
        ], \JSON_THROW_ON_ERROR);

        $client->request('POST', '/api/reports', ['auth_bearer' => $token, 'headers' => ['Content-Type' => 'application/ld+json'], 'body' => $body]);
        self::assertResponseStatusCodeSame(201);

        $client->request('POST', '/api/reports', ['auth_bearer' => $token, 'headers' => ['Content-Type' => 'application/ld+json'], 'body' => $body]);
        self::assertResponseStatusCodeSame(409);
    }

    public function testModerationQueuePrioritizesReportedContent(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        // Un Professor Pending "normal" (cola de sprint 4, sin denuncia).
        $plainProfessor = new Professor();
        $plainProfessor->setFullName('Profesor Pendiente Normal');
        $em->persist($plainProfessor);

        // Un Professor Published pero CON denuncia pendiente.
        $reportedProfessor = new Professor();
        $reportedProfessor->setFullName('Profesor Denunciado')->setStatus(ProfessorStatus::Published);
        $em->persist($reportedProfessor);

        $reporter = $this->createVerifiedUser($em, $hasher, 'queue-reporter@uni.example');

        $report = new Report();
        $report->setReporter($reporter)->setProfessor($reportedProfessor)->setReason(\App\Enum\ReportReason::WrongData);
        $em->persist($report);
        $em->flush();

        $adminToken = $this->jwtFor($client, $em, $hasher, 'queue-admin@uni.example', ['ROLE_ADMIN']);

        $response = $client->request('GET', '/api/admin/moderation', ['auth_bearer' => $adminToken]);
        self::assertResponseIsSuccessful();

        $items = $response->toArray()['member'] ?? $response->toArray()['hydra:member'];
        self::assertNotEmpty($items);
        // El primer elemento debe ser el denunciado, no el pending "normal".
        self::assertTrue($items[0]['reported']);
        self::assertSame((string) $reportedProfessor->getId(), $items[0]['id']);
    }

    public function testUpholdingReportOnReviewHidesItAndDecrementsAggregate(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $ps = $this->persistProfessorSubject($em, 'uni-uphold.example');
        $author = $this->createVerifiedUser($em, $hasher, 'uphold-author@uni.example');

        $review = new Review();
        $review->setUser($author)->setProfessorSubject($ps)
            ->setScoreGlobal(8)->setScoreDifficulty(7)->setScoreWorkload(7)->setScoreExamDifficulty(7);
        $ps->getProfessor()->addReviewScore(8);
        $em->persist($review);

        $reporter = $this->createVerifiedUser($em, $hasher, 'uphold-reporter@uni.example');
        $report = new Report();
        $report->setReporter($reporter)->setReview($review)->setReason(\App\Enum\ReportReason::Inappropriate);
        $em->persist($report);
        $em->flush();

        $adminToken = $this->jwtFor($client, $em, $hasher, 'uphold-admin@uni.example', ['ROLE_ADMIN']);

        $client->request('POST', '/api/reports/'.$report->getId().'/resolve', [
            'auth_bearer' => $adminToken,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode(['action' => 'uphold'], \JSON_THROW_ON_ERROR),
        ]);
        self::assertResponseIsSuccessful();

        $em->clear();
        /** @var ReviewRepository $reviews */
        $reviews = self::getContainer()->get(ReviewRepository::class);
        $reloadedReview = $reviews->find($review->getId());
        self::assertInstanceOf(Review::class, $reloadedReview);
        self::assertSame(ReviewStatus::Hidden, $reloadedReview->getStatus());

        /** @var ProfessorRepository $professors */
        $professors = self::getContainer()->get(ProfessorRepository::class);
        $professor = $professors->find($ps->getProfessor()->getId());
        self::assertInstanceOf(Professor::class, $professor);
        self::assertSame(0, $professor->getReviewCount());

        /** @var ReportRepository $reports */
        $reports = self::getContainer()->get(ReportRepository::class);
        $reloadedReport = $reports->find($report->getId());
        self::assertInstanceOf(Report::class, $reloadedReport);
        self::assertSame(ReportStatus::Resolved, $reloadedReport->getStatus());

        // Idempotencia: resolver de nuevo el mismo report -> 409.
        $client->request('POST', '/api/reports/'.$report->getId().'/resolve', [
            'auth_bearer' => $adminToken,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode(['action' => 'uphold'], \JSON_THROW_ON_ERROR),
        ]);
        self::assertResponseStatusCodeSame(409);
    }

    public function testBanningUserExcludesReviewFromAggregateAndUnbanRestoresIt(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $ps = $this->persistProfessorSubject($em, 'uni-ban.example');
        $author = $this->createVerifiedUser($em, $hasher, 'ban-author@uni.example');

        $review = new Review();
        $review->setUser($author)->setProfessorSubject($ps)
            ->setScoreGlobal(10)->setScoreDifficulty(7)->setScoreWorkload(7)->setScoreExamDifficulty(7);
        $ps->getProfessor()->addReviewScore(10);
        $em->persist($review);
        $em->flush();

        $adminToken = $this->jwtFor($client, $em, $hasher, 'ban-admin@uni.example', ['ROLE_ADMIN']);

        $client->request('POST', '/api/users/'.$author->getId().'/ban', [
            'auth_bearer' => $adminToken,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode(['action' => 'ban'], \JSON_THROW_ON_ERROR),
        ]);
        self::assertResponseIsSuccessful();

        $em->clear();
        /** @var ProfessorRepository $professors */
        $professors = self::getContainer()->get(ProfessorRepository::class);
        $professor = $professors->find($ps->getProfessor()->getId());
        self::assertInstanceOf(Professor::class, $professor);
        self::assertSame(0, $professor->getReviewCount());

        $client->request('POST', '/api/users/'.$author->getId().'/ban', [
            'auth_bearer' => $adminToken,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode(['action' => 'unban'], \JSON_THROW_ON_ERROR),
        ]);
        self::assertResponseIsSuccessful();

        $em->clear();
        $professor = $professors->find($ps->getProfessor()->getId());
        self::assertInstanceOf(Professor::class, $professor);
        self::assertSame(1, $professor->getReviewCount());
        self::assertSame(10, $professor->getSumScoreGlobal());
    }

    public function testConfirmingOrRejectingAProfessorClosesItsPendingReports(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $userToken = $this->jwtFor($client, $em, $hasher, 'close-user@uni.example');
        $adminToken = $this->jwtFor($client, $em, $hasher, 'close-admin@uni.example', ['ROLE_ADMIN']);

        foreach (['dismiss' => 'dismissed', 'reject' => 'resolved', 'hide' => 'pending'] as $action => $expected) {
            $professor = new Professor();
            $professor->setFullName('Profesor Denunciado')->setStatus(ProfessorStatus::Published);
            $em->persist($professor);
            $em->flush();
            $id = (string) $professor->getId();

            $report = $client->request('POST', '/api/reports', [
                'auth_bearer' => $userToken,
                'headers' => ['Content-Type' => 'application/ld+json'],
                'body' => json_encode(['professor' => '/api/professors/'.$id, 'reason' => 'wrong_data'], \JSON_THROW_ON_ERROR),
            ])->toArray();

            $client->request('POST', '/api/professors/'.$id.'/moderate', [
                'auth_bearer' => $adminToken,
                'headers' => ['Content-Type' => 'application/ld+json'],
                'body' => json_encode(['action' => $action], \JSON_THROW_ON_ERROR),
            ]);
            self::assertResponseIsSuccessful();

            $data = $client->request('GET', '/api/reports/'.$report['id'], ['auth_bearer' => $adminToken])->toArray();
            self::assertSame($expected, $data['status'], $action);

            $queue = $client->request('GET', '/api/admin/moderation', ['auth_bearer' => $adminToken])->toArray()['member'];
            self::assertSame('pending' === $expected, \in_array($id, array_column($queue, 'id'), true), $action);
        }
    }
}
