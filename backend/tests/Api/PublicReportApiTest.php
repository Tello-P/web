<?php

namespace App\Tests\Api;

use App\Entity\Degree;
use App\Entity\Professor;
use App\Entity\ProfessorSubject;
use App\Entity\Report;
use App\Entity\Review;
use App\Entity\Subject;
use App\Enum\ReportReason;
use App\Enum\ReportStatus;
use App\Enum\ReviewStatus;
use App\Repository\ReportRepository;
use App\Service\AcademicYear;
use App\Service\ReportFlag;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Denuncias sin cuenta, correos a quien denuncia y aviso público automático.
 */
final class PublicReportApiTest extends PilotTestCase
{
    private const TEXT = 'Este texto es privado';
    private const CONTACT = 'denunciante@example.com';

    private function iri(ProfessorSubject $pair, string $type): string
    {
        return match ($type) {
            'professor' => '/api/professors/'.$pair->getProfessor()->getId(),
            'subject' => '/api/subjects/'.$pair->getSubject()->getId(),
            default => '/api/degrees/'.$pair->getSubject()->getDegree()->getId(),
        };
    }

    private function review(ProfessorSubject $pair, string $author = 'reviewer'): Review
    {
        $this->login($author);
        $pair = $this->fresh($pair);
        $review = (new Review())->setUser($this->user($author))->setProfessorSubject($pair)
            ->setScoreGlobal(3)->setScoreDifficulty(5)->setScoreWorkload(5)->setAcademicYear(AcademicYear::current());
        $pair->addReviewScore(3);
        $this->em->persist($review);
        $this->em->flush();

        return $review;
    }

    /** Otras reseñas alrededor de la que se denuncia. */
    private function publish(ProfessorSubject $pair): void
    {
        for ($i = 0; $i < 2; ++$i) {
            $this->review($pair, 'filler-'.$i);
        }
    }

    /**
     * @return list<Report>
     */
    private function reports(): array
    {
        return self::getContainer()->get(ReportRepository::class)->findAll();
    }

    #[DataProvider('targets')]
    public function testAnonymousReportIsAcknowledgedAndItsTextStaysPrivate(string $type): void
    {
        $iri = $this->iri($this->pair(), $type);

        $answer = $this->api(201, 'POST', '/api/reports', [$type => $iri, 'reason' => 'illegal', 'reasonOtherText' => self::TEXT, 'contactEmail' => self::CONTACT]);

        self::assertSame(['@context', '@id', '@type', 'id', 'reason', 'status', 'createdAt'], array_keys($answer));
        $mails = $this->mails();
        self::assertCount(1, $mails);
        self::assertSame(self::CONTACT, $mails[0]['to']);
        self::assertStringNotContainsString(self::TEXT, $mails[0]['text'], 'El formulario no sirve para enviar mensajes a terceros.');
        self::assertNull($this->reports()[0]->getReporter());

        $public = json_encode($this->api(200, 'GET', $iri), \JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString(self::TEXT, $public);
        self::assertStringNotContainsString(self::CONTACT, $public);
        $this->api(401, 'GET', '/api/reports');
        $this->api(401, 'GET', $answer['@id']);
        $this->api(403, 'GET', $answer['@id'], null, $this->login('curious'));

        $admin = $this->admin();
        self::assertSame(self::TEXT, $this->api(200, 'GET', $answer['@id'], null, $admin)['reasonOtherText']);
        self::assertStringNotContainsString(self::CONTACT, json_encode($this->api(200, 'GET', '/api/reports', null, $admin), \JSON_THROW_ON_ERROR));

        $queued = $this->queued($admin, $type, basename($iri));
        self::assertNotNull($queued);
        self::assertTrue($queued['reported']);
        self::assertSame($answer['id'], $queued['reports'][0]['id']);
        self::assertSame(self::TEXT, $queued['reports'][0]['text']);
    }

    /**
     * @return iterable<array{string}>
     */
    public static function targets(): iterable
    {
        yield ['professor'];
        yield ['subject'];
        yield ['degree'];
    }

    public function testInvalidReportsAreRejected(): void
    {
        $pair = $this->pair();
        $professor = $this->iri($pair, 'professor');

        foreach ([
            ['reason' => 'wrong_data'],
            ['professor' => $professor, 'subject' => $this->iri($pair, 'subject'), 'reason' => 'wrong_data'],
            ['professor' => $professor, 'reason' => 'other'],
            ['professor' => $professor, 'reason' => 'other', 'reasonOtherText' => '   '],
            ['professor' => $professor, 'reason' => 'illegal', 'reasonOtherText' => self::TEXT],
            ['professor' => $professor, 'reason' => 'illegal', 'contactEmail' => self::CONTACT],
            ['professor' => $professor, 'reason' => 'wrong_data', 'contactEmail' => 'no-es-un-correo'],
            ['professor' => $professor, 'reason' => 'other', 'reasonOtherText' => str_repeat('a', 1001)],
        ] as $body) {
            $this->api(422, 'POST', '/api/reports', $body);
        }
        // Ya no se denuncian personas ni comentarios.
        $this->api(422, 'POST', '/api/reports', ['targetUser' => '/api/users/x', 'reason' => 'wrong_data']);
        $this->api(404, 'POST', '/api/reports', ['professor' => '/api/professors/no-existe', 'reason' => 'wrong_data']);
        self::assertSame([], $this->reports());
    }

    public function testHoneypotLooksTheSameAndLeavesNothing(): void
    {
        $body = ['professor' => $this->iri($this->pair(), 'professor'), 'reason' => 'wrong_data', 'contactEmail' => self::CONTACT];
        $trapped = $this->api(201, 'POST', '/api/reports', $body + ['honeypot' => 'spam']);
        self::assertCount(0, $this->mails());
        self::assertSame([], $this->reports());
        self::assertSame(array_keys($this->api(201, 'POST', '/api/reports', $body)), array_keys($trapped));
    }

    public function testUpholdingAReviewReportHidesItAndDismissingLeavesIt(): void
    {
        $admin = $this->admin();
        $pair = $this->pair();
        $this->publish($pair);
        $body = ['reason' => 'inappropriate', 'contactEmail' => self::CONTACT];

        foreach (['dismiss' => ReviewStatus::Published, 'uphold' => ReviewStatus::Hidden] as $action => $expected) {
            $review = $this->review($pair, 'reviewer-'.$action);
            $before = $this->fresh($pair)->getReviewCount();
            $id = $this->api(201, 'POST', '/api/reports', ['review' => (string) $review->getPublicId()] + $body)['id'];
            self::assertNotNull($this->queued($admin, 'review', (string) $review->getId()));

            $this->api(200, 'POST', '/api/reports/'.$id.'/resolve', ['action' => $action], $admin);
            $mails = $this->mails();
            self::assertCount(1, $mails);
            self::assertStringContainsString('uphold' === $action ? 'Tenías razón' : 'se queda como estaba', $mails[0]['text']);

            self::assertSame($expected, $this->fresh($review)->getStatus());
            self::assertSame($before - ('uphold' === $action ? 1 : 0), $this->fresh($pair)->getReviewCount());
            self::assertNull($this->queued($admin, 'review', (string) $review->getId()));
        }
    }

    public function testAHiddenReviewCannotBeReported(): void
    {
        $pair = $this->pair();
        $this->publish($pair);
        $review = $this->review($pair);
        $body = ['review' => (string) $review->getPublicId(), 'reason' => 'wrong_data'];
        $this->api(201, 'POST', '/api/reports', $body);

        $this->fresh($review)->setStatus(ReviewStatus::Hidden);
        $this->em->flush();
        $this->api(404, 'POST', '/api/reports', $body);
        $this->api(404, 'POST', '/api/reports', ['review' => (string) $review->getId(), 'reason' => 'wrong_data']);
    }

    public function testHidingAReviewClosesItsReports(): void
    {
        $admin = $this->admin();
        $pair = $this->pair();
        $this->publish($pair);
        $review = $this->review($pair);
        $this->api(201, 'POST', '/api/reports', ['review' => (string) $review->getPublicId(), 'reason' => 'inappropriate', 'contactEmail' => self::CONTACT]);

        $this->api(200, 'POST', '/api/reviews/'.$review->getId().'/moderate', ['action' => 'hide'], $admin);

        self::assertCount(1, $this->mails());
        self::assertSame(ReportStatus::Resolved, $this->reports()[0]->getStatus());
        self::assertNull($this->queued($admin, 'review', (string) $review->getId()));
    }

    public function testRejectingASubjectClosesItsReports(): void
    {
        $admin = $this->admin();
        $subject = $this->iri($this->pair(), 'subject');
        $this->api(201, 'POST', '/api/reports', ['subject' => $subject, 'reason' => 'inappropriate', 'contactEmail' => self::CONTACT]);

        $this->api(200, 'POST', $subject.'/moderate', ['action' => 'reject'], $admin);

        self::assertCount(1, $this->mails());
        self::assertSame(ReportStatus::Resolved, $this->reports()[0]->getStatus());
        self::assertNull($this->queued($admin, 'subject', basename($subject)));
    }

    public function testTheNoticeAppearsWithTheReportAndGoesWithTheDecision(): void
    {
        $admin = $this->admin();
        $professor = $this->iri($this->pair(), 'professor');
        $report = ['professor' => $professor, 'reason' => 'wrong_data'];

        self::assertFalse($this->api(200, 'GET', $professor)['reported']);

        $first = $this->api(201, 'POST', '/api/reports', $report)['id'];
        $data = $this->api(200, 'GET', $professor);
        self::assertTrue($data['reported']);
        self::assertStringNotContainsString($first, json_encode($data, \JSON_THROW_ON_ERROR));
        self::assertTrue($this->api(200, 'GET', '/api/professors')['member'][0]['reported']);

        $this->api(200, 'POST', '/api/reports/'.$first.'/resolve', ['action' => 'dismiss'], $admin);
        self::assertFalse($this->api(200, 'GET', $professor)['reported']);

        // Denunciar otra vez entra en la cola, pero no reactiva el aviso.
        $this->api(201, 'POST', '/api/reports', $report);
        self::assertFalse($this->api(200, 'GET', $professor)['reported']);
        self::assertNotNull($this->queued($admin, 'professor', basename($professor)));

        // Pasados 30 días, sí.
        $dismissed = $this->em->find(Report::class, $first);
        self::assertInstanceOf(Report::class, $dismissed);
        $dismissed->setResolvedAt(new \DateTimeImmutable('-31 days'));
        $this->em->flush();
        self::assertTrue($this->api(200, 'GET', $professor)['reported']);
    }

    public function testReportFlagCoversEveryTypeAndOnlyThatContent(): void
    {
        $reported = $this->pair('Una Docente');
        $clean = $this->pair('Otra Docente');
        $reviews = [$this->review($reported, 'one'), $this->review($clean, 'two')];
        $flag = self::getContainer()->get(ReportFlag::class);

        foreach ([
            'professor' => [$reported->getProfessor(), $clean->getProfessor()],
            'subject' => [$reported->getSubject(), $clean->getSubject()],
            'degree' => [$reported->getSubject()->getDegree(), $clean->getSubject()->getDegree()],
            'review' => $reviews,
        ] as $type => [$target, $other]) {
            $ids = [(string) $target->getId(), (string) $other->getId()];
            self::assertSame([], $flag->reportedIds($type, $ids));

            // Una denuncia que se confirmó antes no silencia las siguientes.
            foreach ([ReportStatus::Resolved, ReportStatus::Pending, ReportStatus::Pending] as $status) {
                $report = (new Report())->setReason(ReportReason::WrongData)->setStatus($status)
                    ->setResolvedAt(ReportStatus::Resolved === $status ? new \DateTimeImmutable() : null);
                match (true) {
                    $target instanceof Professor => $report->setProfessor($target),
                    $target instanceof Subject => $report->setSubject($target),
                    $target instanceof Degree => $report->setDegree($target),
                    $target instanceof Review => $report->setReview($target),
                };
                $this->em->persist($report);
            }
            $this->em->flush();

            self::assertSame([$ids[0]], $flag->reportedIds($type, $ids));
        }

        self::assertSame([], $flag->reportedIds('professor', []));
        $this->expectException(\InvalidArgumentException::class);
        $flag->reportedIds('user', ['x']);
    }

    public function testASpikeOfReviewsIsQueuedWithoutHidingAnything(): void
    {
        $admin = $this->admin();
        $pair = $this->pair('Docente Popular');
        for ($i = 1; $i < 10; ++$i) {
            $this->review($pair, 'fan-'.$i);
        }
        $id = (string) $pair->getProfessor()->getId();
        self::assertNull($this->queued($admin, 'spike', $id));

        $this->review($pair, 'fan-10');
        $spike = $this->queued($admin, 'spike', $id);
        self::assertNotNull($spike);
        self::assertSame('Docente Popular', $spike['summary']);
        self::assertStringContainsString('10 reseñas', $spike['context']);
        $this->api(200, 'GET', '/api/professors/'.$id);

        $this->em->getConnection()->executeStatement("UPDATE review SET created_at = created_at - INTERVAL '25 hours'");
        self::assertNull($this->queued($admin, 'spike', $id));
    }

    public function testQueueAndHistoryLetAnAdminDecideWithoutLookingElsewhere(): void
    {
        $admin = $this->admin();
        $pair = $this->pair();
        $this->publish($pair);
        $review = $this->review($pair);
        $professorId = (string) $pair->getProfessor()->getId();
        $report = $this->api(201, 'POST', '/api/reports', ['review' => (string) $review->getPublicId(), 'reason' => 'wrong_data'])['id'];

        $item = $this->queued($admin, 'review', (string) $review->getId());
        self::assertSame($professorId, $item['professor']['id'] ?? null);
        self::assertSame(3, $item['review']['scoreGlobal'] ?? null);
        self::assertSame((string) $review->getUser()->getId(), $item['review']['author']['id'] ?? null);
        self::assertStringNotContainsString('@uni.example', json_encode($item, \JSON_THROW_ON_ERROR));

        $this->api(200, 'POST', '/api/reports/'.$report.'/resolve', ['action' => 'uphold'], $admin);
        self::assertSame([], $this->api(200, 'GET', '/api/reports?status=pending', null, $admin)['member']);
        $row = $this->api(200, 'GET', '/api/reports?status=resolved', null, $admin)['member'][0];
        self::assertSame('Reseña sobre Elena Prado Vidal en Asignatura de Pruebas', $row['target']['label']);

        $this->fresh($review)->setDeletedAt(new \DateTime());
        $this->em->flush();
        $this->em->clear();
        $row = $this->api(200, 'GET', '/api/reports?status=resolved', null, $admin)['member'][0];
        self::assertSame('Reseña borrada por su autor', $row['target']['label']);
    }

    public function testCorrectingAgreesWithTheReporterAndKeepsTheContent(): void
    {
        $admin = $this->admin();
        $professor = $this->iri($this->pair(), 'professor');
        $id = $this->api(201, 'POST', '/api/reports', ['professor' => $professor, 'reason' => 'wrong_data', 'contactEmail' => self::CONTACT])['id'];

        self::assertSame('resolved', $this->api(200, 'POST', '/api/reports/'.$id.'/resolve', ['action' => 'correct'], $admin)['status']);

        self::assertStringContainsString('Tenías razón', $this->mails()[0]['text']);
        self::assertFalse($this->api(200, 'GET', $professor)['reported']);
    }

    public function testAReportOnAReviewItsAuthorDeletedCanStillBeResolved(): void
    {
        $admin = $this->admin();
        $pair = $this->pair();
        $this->publish($pair);
        $review = $this->review($pair);
        $id = $this->api(201, 'POST', '/api/reports', ['review' => (string) $review->getPublicId(), 'reason' => 'inappropriate'])['id'];
        $this->fresh($review)->setDeletedAt(new \DateTime());
        $this->em->flush();
        $this->em->clear();

        self::assertSame('resolved', $this->api(200, 'POST', '/api/reports/'.$id.'/resolve', ['action' => 'uphold'], $admin)['status']);
    }

    public function testUpholdingClosesTheOtherReportsOfTheSameContentOnce(): void
    {
        $admin = $this->admin();
        $professor = $this->iri($this->pair(), 'professor');
        $body = ['professor' => $professor, 'reason' => 'inappropriate', 'contactEmail' => self::CONTACT];
        $first = $this->api(201, 'POST', '/api/reports', $body)['id'];
        $this->api(201, 'POST', '/api/reports', ['contactEmail' => 'otra@example.com'] + $body);

        $this->api(200, 'POST', '/api/reports/'.$first.'/resolve', ['action' => 'uphold'], $admin);

        self::assertCount(2, $this->mails(), 'Una respuesta a cada persona.');
        self::assertNull($this->queued($admin, 'professor', basename($professor)));
    }
}
