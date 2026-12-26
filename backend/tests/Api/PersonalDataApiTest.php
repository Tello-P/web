<?php

namespace App\Tests\Api;

use App\Entity\Report;
use App\Entity\Review;
use App\Entity\UniversityDomain;
use App\Enum\CatalogStatus;
use App\Enum\ProfessorStatus;
use App\Enum\ReportReason;
use App\Enum\UniversityDomainKind;
use App\Service\AcademicYear;

/** Derechos sobre los datos de quien tiene cuenta y de quien no es docente. */
final class PersonalDataApiTest extends PilotTestCase
{
    /** @return array<string, mixed> */
    private function body(string $subject, string $type): array
    {
        return ['subject' => $subject, 'type' => $type, 'requesterName' => 'Ana Ruiz', 'requesterEmail' => 'ana@example.com', 'message' => 'Es sobre mis datos'];
    }

    private function review(string $author): Review
    {
        $pair = $this->pair();
        $review = (new Review())->setUser($this->user($author))->setProfessorSubject($pair)
            ->setScoreGlobal(7)->setScoreDifficulty(5)->setScoreWorkload(5)->setAcademicYear(AcademicYear::current());
        $this->em->persist($review);
        $this->em->flush();

        return $review;
    }

    public function testARequestMustSayWhoseDataItIsAbout(): void
    {
        foreach (['professor', 'other'] as $subject) {
            $this->api(422, 'POST', '/api/data_requests', $this->body($subject, 'acceso'));
            $this->api(201, 'POST', '/api/data_requests', $this->body($subject, 'acceso') + ['about' => 'Denuncié una ficha con este correo']);
        }
        $this->api(422, 'POST', '/api/data_requests', array_diff_key($this->body('other', 'acceso'), ['subject' => 1]) + ['about' => 'x']);
        $this->api(422, 'POST', '/api/data_requests', $this->body('other', 'replica') + ['about' => 'x']);
        // Con cuenta: hace falta la sesión, y acceso y baja los hace cada cual.
        $this->api(403, 'POST', '/api/data_requests', $this->body('account', 'rectificacion'));
        $this->api(422, 'POST', '/api/data_requests', $this->body('account', 'supresion'), $this->login('ana'));
    }

    public function testARequestFromAnAccountIsVerifiedByTheSessionAndHidesTheEmail(): void
    {
        $admin = $this->admin();
        $student = $this->login('ana');
        $request = $this->api(201, 'POST', '/api/data_requests', $this->body('account', 'rectificacion'), $student)['@id'];

        $seen = $this->api(200, 'GET', $request, null, $admin);
        self::assertNotNull($seen['identityVerifiedAt'] ?? null);
        self::assertSame('/api/users/'.$this->user('ana')->getId(), $seen['account']);
        self::assertStringNotContainsString('@uni.example', json_encode($seen, \JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString('ana@example.com', json_encode($seen, \JSON_THROW_ON_ERROR));

        $this->api(200, 'POST', $request.'/resolve', ['action' => 'move_to_in_review'], $admin);
        $this->api(200, 'POST', $request.'/resolve', ['action' => 'resolve', 'resolutionNote' => 'Ya está cambiado.'], $admin);
        $mail = $this->mails()[0];
        self::assertSame('ana@uni.example', $mail['to']);
        self::assertStringContainsString('Ya está cambiado.', $mail['text']);

        $this->api(204, 'DELETE', '/api/users/'.$this->user('ana')->getId(), null, $student);
        self::assertArrayNotHasKey('requesterMessage', $this->api(200, 'GET', $request, null, $admin));
    }

    public function testErasingSomeoneWithoutProfileForgetsTheirContact(): void
    {
        $admin = $this->admin();
        $professor = $this->pair()->getProfessor();
        $report = (new Report())->setProfessor($professor)->setReason(ReportReason::Other)->setReasonOtherText('Soy Ana')->setContactEmail('Ana@example.com');
        $this->em->persist($report);
        $this->em->flush();
        $request = $this->api(201, 'POST', '/api/data_requests', $this->body('other', 'supresion') + ['about' => 'Denuncié una ficha'])['@id'];
        self::assertSame(1, preg_match('/token=(\w+)/', $this->mails()[0]['text'], $match));
        $this->api(204, 'POST', '/api/data_requests/confirm', ['token' => $match[1] ?? '']);

        foreach (['move_to_in_review', 'verify_identity', 'resolve'] as $action) {
            $this->api(200, 'POST', $request.'/resolve', ['action' => $action], $admin);
        }

        $report = $this->fresh($report);
        self::assertNull($report->getContactEmail());
        self::assertNull($report->getReasonOtherText());
        self::assertSame(ProfessorStatus::Published, $this->fresh($professor)->getStatus());
        self::assertStringNotContainsString('ana@example.com', json_encode($this->api(200, 'GET', $request, null, $admin), \JSON_THROW_ON_ERROR));
    }

    public function testTheAdminSeesWhetherTheEmailBelongsToThatUniversity(): void
    {
        $admin = $this->admin();
        $pair = $this->pair();
        $university = $pair->getSubject()->getDegree()->getUniversity();
        $this->em->persist((new UniversityDomain())->setDomain('profes.example')->setKind(UniversityDomainKind::Staff)->setUniversity($university));
        $this->em->flush();
        $body = $this->body('professor', 'acceso') + ['professor' => '/api/professors/'.$pair->getProfessor()->getId()];

        $mine = $this->api(201, 'POST', '/api/data_requests', ['requesterEmail' => 'elena@profes.example'] + $body)['@id'];
        self::assertSame(
            ['university' => 'Universidad de Pruebas', 'kind' => 'staff', 'matchesProfessor' => true],
            $this->api(200, 'GET', $mine, null, $admin)['institutionalEmail'],
        );
        $public = $this->api(201, 'POST', '/api/data_requests', $body);
        self::assertArrayNotHasKey('institutionalEmail', $public);
        self::assertArrayNotHasKey('account', $public);
        self::assertNull($this->api(200, 'GET', $public['@id'], null, $admin)['institutionalEmail'] ?? null);
    }

    public function testDownloadingMyDataNeedsThePasswordAndContainsOnlyMine(): void
    {
        $token = $this->login('ana');
        $this->login('otra');
        $mine = $this->review('ana');
        $deleted = $this->review('ana')->setDeletedAt(new \DateTime());
        $other = $this->review('otra');
        $this->em->flush();

        $this->api(401, 'POST', '/api/me/export', ['password' => 'x']);
        $this->api(403, 'POST', '/api/me/export', ['password' => 'no-es-esta'], $token);
        $data = $this->api(200, 'POST', '/api/me/export', ['password' => 'a-strong-password'], $token);

        self::assertSame('ana@uni.example', $data['cuenta']['correo']);
        self::assertEqualsCanonicalizing([(string) $mine->getId(), (string) $deleted->getId()], array_column($data['resenas'], 'id'));
        self::assertStringNotContainsString((string) $other->getId(), json_encode($data, \JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString('otra@', json_encode($data, \JSON_THROW_ON_ERROR));
    }

    public function testMyReviewsSayWhatWasWithdrawnAndCannotBeEdited(): void
    {
        $token = $this->login('ana');
        $review = $this->review('ana');
        $url = '/api/reviews/'.$review->getId();
        $body = ['professorSubject' => '/api/professor_subjects/'.$review->getProfessorSubject()->getId(), 'scoreGlobal' => 9, 'scoreDifficulty' => 5, 'scoreWorkload' => 5, 'academicYear' => AcademicYear::current(), 'attested' => true];
        $availability = fn (): string => $this->api(200, 'GET', '/api/me/reviews', null, $token)['member'][0]['availability'];
        self::assertSame('public', $availability());

        $link = $review->getProfessorSubject();
        foreach (['link' => $link, 'subject' => $link->getSubject(), 'degree' => $link->getSubject()->getDegree()] as $part => $item) {
            $this->fresh($item)->setStatus(CatalogStatus::Rejected);
            $this->em->flush();
            self::assertSame($part, $availability());
            $this->assertCannotEdit($url, $body, $token);
            $this->fresh($item)->setStatus(CatalogStatus::Published);
            $this->em->flush();
        }

        foreach ([ProfessorStatus::Hidden, ProfessorStatus::Rejected] as $status) {
            $this->fresh($link->getProfessor())->setStatus($status);
            $this->em->flush();
            self::assertSame('professor', $availability());
        }
        $this->api(204, 'DELETE', $url, null, $token);
    }

    /**
     * El vínculo retirado puede no resolverse ya en el cuerpo (400) o chocar en el
     * processor (409); lo que importa es que no se guarda.
     *
     * @param array<string, mixed> $body
     */
    private function assertCannotEdit(string $url, array $body, string $token): void
    {
        $status = $this->client->request('PUT', $url, ['auth_bearer' => $token, 'headers' => ['Content-Type' => 'application/ld+json'], 'body' => json_encode($body, \JSON_THROW_ON_ERROR)])->getStatusCode();
        self::assertContains($status, [400, 409]);
    }
}
