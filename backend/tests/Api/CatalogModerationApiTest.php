<?php

namespace App\Tests\Api;

use App\Entity\Subject;
use App\Enum\CatalogStatus;

/**
 * Lo que propone un estudiante no existe para nadie más hasta que un admin lo
 * aprueba: ni en listados, ni por enlace, ni como IRI, ni en la búsqueda, ni en
 * los mensajes de error.
 */
final class CatalogModerationApiTest extends PilotTestCase
{
    private const SECRET = 'Zurbarán';

    /**
     * @return array{degree: string, subject: string, professor: string, link: string}
     */
    private function propose(string $token): array
    {
        $university = '/api/universities/'.$this->university()->getId();
        $degree = $this->api(201, 'POST', '/api/degrees', ['name' => 'Grado '.self::SECRET, 'university' => $university], $token);
        $subject = $this->api(201, 'POST', '/api/subjects', ['name' => 'Asignatura '.self::SECRET, 'year' => 1, 'degree' => $degree['@id']], $token);
        $professor = $this->api(201, 'POST', '/api/professors', ['fullName' => 'Docente '.self::SECRET], $token);
        $link = $this->api(201, 'POST', '/api/professor_subjects', ['professor' => $professor['@id'], 'subject' => $subject['@id']], $token);

        foreach ([$degree, $subject, $professor, $link] as $created) {
            self::assertSame('pending', $created['status']);
        }

        return ['degree' => $degree['@id'], 'subject' => $subject['@id'], 'professor' => $professor['@id'], 'link' => $link['@id']];
    }

    public function testPendingProposalsAreInvisibleToEveryoneButTheirAuthorAndAdmins(): void
    {
        $author = $this->login('author');
        $other = $this->login('other');
        $admin = $this->admin();
        $iris = $this->propose($author);
        $published = $this->pair('Docente Publicado');
        $lists = ['/api/degrees?itemsPerPage=100', '/api/subjects?itemsPerPage=100', '/api/professors?itemsPerPage=100', '/api/professor_subjects?itemsPerPage=100', '/api/universities?itemsPerPage=100', '/api/professors/search?name='.urlencode(self::SECRET)];

        foreach ([null, $other] as $outsider) {
            foreach ($lists as $list) {
                $body = json_encode($this->api(200, 'GET', $list, null, $outsider), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
                self::assertStringNotContainsString(self::SECRET, $body, $list);
                foreach ($iris as $iri) {
                    self::assertStringNotContainsString($iri, $body, $list);
                }
            }
            foreach ($iris as $iri) {
                $this->api(404, 'GET', $iri, null, $outsider);
            }
        }

        foreach ([$author, $admin] as $insider) {
            foreach ($iris as $iri) {
                $this->api(200, 'GET', $iri, null, $insider);
            }
            self::assertCount(1, $this->api(200, 'GET', '/api/professors/search?name='.urlencode(self::SECRET), null, $insider)['member']);
        }

        // Como IRI dentro de otra petición, lo ajeno falla igual que lo inexistente.
        $missing = static fn (string $iri): string => substr($iri, 0, -4).'0000';
        foreach ([
            ['/api/subjects', ['name' => 'Colada', 'year' => 1], 'degree', $iris['degree']],
            ['/api/professor_subjects', ['professor' => '/api/professors/'.$published->getProfessor()->getId()], 'subject', $iris['subject']],
            ['/api/professor_subjects', ['subject' => '/api/subjects/'.$published->getSubject()->getId()], 'professor', $iris['professor']],
        ] as [$path, $body, $field, $iri]) {
            $hidden = $this->api(400, 'POST', $path, $body + [$field => $iri], $other);
            $absent = $this->api(400, 'POST', $path, $body + [$field => $missing($iri)], $other);
            self::assertStringNotContainsString(self::SECRET, json_encode($hidden, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE));
            self::assertSame(str_replace($missing($iri), $iri, $absent['detail']), $hidden['detail']);
        }

        // Ni editarlo ni denunciarlo.
        $this->api(404, 'PUT', $iris['degree'], ['name' => 'Ajeno'], $other);
        foreach (['degree', 'subject', 'professor'] as $type) {
            $this->api(404, 'POST', '/api/reports', [$type => $iris[$type], 'reason' => 'wrong_data'], $other);
        }
    }

    public function testAPublishedProfessorDoesNotRevealItsPendingLinks(): void
    {
        $author = $this->login('author');
        $pair = $this->pair('Docente Publicado');
        $professor = '/api/professors/'.$pair->getProfessor()->getId();
        $elsewhere = $this->pair('Otro Docente', $this->university('Otra Universidad'));
        $subject = $this->api(201, 'POST', '/api/subjects', ['name' => 'Asignatura '.self::SECRET, 'year' => 1, 'degree' => '/api/degrees/'.$elsewhere->getSubject()->getDegree()->getId()], $author);
        $link = $this->api(201, 'POST', '/api/professor_subjects', ['professor' => $professor, 'subject' => $subject['@id']], $author);
        $this->api(201, 'POST', '/api/professor_subjects', ['professor' => $professor, 'subject' => '/api/subjects/'.$elsewhere->getSubject()->getId()], $author);

        $found = $this->api(200, 'GET', '/api/professors/search?name=Docente Publicado')['member'][0];
        self::assertSame(['Asignatura de Pruebas'], $found['subjectNames']);
        $links = array_column($this->api(200, 'GET', '/api/professor_subjects?professor='.$pair->getProfessor()->getId())['member'], '@id');
        self::assertNotContains($link['@id'], $links);

        // Un vínculo sin aprobar no lo coloca en la otra universidad.
        $filter = '/api/professors?professorSubjects.subject.degree.university=';
        self::assertCount(1, $this->api(200, 'GET', $filter.$elsewhere->getSubject()->getDegree()->getUniversity()->getId())['member']);
        self::assertCount(1, $this->api(200, 'GET', $filter.$pair->getSubject()->getDegree()->getUniversity()->getId())['member']);
    }

    public function testApprovingFollowsTheHierarchyAndTellsTheAuthor(): void
    {
        $author = $this->login('author');
        $admin = $this->admin();
        $iris = $this->propose($author);

        foreach (['link', 'subject'] as $tooSoon) {
            $this->api(409, 'POST', $iris[$tooSoon].'/moderate', ['action' => 'approve'], $admin);
        }

        foreach (['degree', 'subject', 'professor', 'link'] as $type) {
            $this->api(403, 'POST', $iris[$type].'/moderate', ['action' => 'approve'], $author);
            self::assertSame('published', $this->api(200, 'POST', $iris[$type].'/moderate', ['action' => 'approve'], $admin)['status']);
            $mails = $this->mails();
            self::assertCount(1, $mails, $type);
            self::assertSame('author@uni.example', $mails[0]['to']);
            self::assertStringNotContainsString('Docente '.self::SECRET, $mails[0]['text'], 'El nombre de un docente no se manda por correo.');
            $this->api(200, 'GET', $iris[$type]);
        }

        $this->api(409, 'POST', $iris['degree'].'/moderate', ['action' => 'approve'], $admin);
        $this->api(422, 'POST', $iris['degree'].'/moderate', ['action' => 'publish'], $admin);
        // Aprobado, su autor ya no puede cambiar un texto que es público.
        $this->api(403, 'PUT', $iris['degree'], ['name' => 'Otro nombre'], $author);
    }

    public function testRejectingAParentRejectsWhatHangsFromIt(): void
    {
        $author = $this->login('author');
        $admin = $this->admin();
        $iris = $this->propose($author);

        $this->api(200, 'POST', $iris['degree'].'/moderate', ['action' => 'reject'], $admin);
        self::assertCount(3, $this->mails(), 'Grado, asignatura y vínculo.');

        foreach (['degree', 'subject', 'link'] as $type) {
            self::assertSame('rejected', $this->api(200, 'GET', $iris[$type], null, $admin)['status']);
            $this->api(404, 'GET', $iris[$type], null, $author);
        }
        self::assertSame(['professor'], array_column($this->api(200, 'GET', '/api/admin/moderation', null, $admin)['member'], 'type'));
    }

    public function testWithdrawingAPublishedParentHidesItsChildren(): void
    {
        $admin = $this->admin();
        $pair = $this->pair();
        $degree = '/api/degrees/'.$pair->getSubject()->getDegree()->getId();

        $this->api(200, 'POST', $degree.'/moderate', ['action' => 'reject'], $admin);
        self::assertCount(0, $this->mails(), 'Nadie lo propuso.');

        $this->api(404, 'GET', $degree);
        $this->api(404, 'GET', '/api/subjects/'.$pair->getSubject()->getId());
        $this->api(404, 'GET', '/api/professor_subjects/'.$pair->getId());
        self::assertSame(CatalogStatus::Published, $this->em->find(Subject::class, $pair->getSubject()->getId())?->getStatus());

        $this->api(200, 'POST', $degree.'/moderate', ['action' => 'approve'], $admin);
        $this->api(200, 'GET', '/api/professor_subjects/'.$pair->getId());
    }

    public function testWhatAnAdminCreatesIsPublishedAndTheQueueExplainsTheRest(): void
    {
        $author = $this->login('author');
        $admin = $this->admin();
        $iris = $this->propose($author);
        $authorId = (string) $this->user('author')->getId();

        $own = $this->api(201, 'POST', '/api/degrees', ['name' => 'Grado Oficial', 'university' => '/api/universities/'.$this->university()->getId()], $admin);
        self::assertSame('published', $own['status']);

        $queue = $this->api(200, 'GET', '/api/admin/moderation', null, $admin)['member'];
        self::assertSame(['degree', 'subject', 'professor', 'professor_subject'], array_column($queue, 'type'));
        self::assertSame(array_map(basename(...), [$iris['degree'], $iris['subject'], $iris['professor'], $iris['link']]), array_column($queue, 'id'));
        foreach ($queue as $item) {
            self::assertSame(['id' => $authorId], $item['proposedBy']);
            self::assertFalse($item['reported']);
            self::assertStringContainsString('Universidad de Pruebas', $item['context']);
        }
        self::assertStringNotContainsString('author@uni.example', json_encode($queue, \JSON_THROW_ON_ERROR));
    }

    public function testMissingParentIs422(): void
    {
        $author = $this->login('author');
        $this->api(422, 'POST', '/api/degrees', ['name' => 'Sin universidad'], $author);
        $this->api(422, 'POST', '/api/subjects', ['name' => 'Sin grado', 'year' => 1], $author);
        $this->api(422, 'POST', '/api/professor_subjects', [], $author);
        $this->api(422, 'POST', '/api/degrees', ['name' => str_repeat('a', 256), 'university' => '/api/universities/'.$this->university()->getId()], $author);
    }

    public function testAnAdminEditKeepsAuthorAndStatus(): void
    {
        $author = $this->login('author');
        $admin = $this->admin();
        $iris = $this->propose($author);

        foreach (['degree' => 'name', 'subject' => 'name', 'professor' => 'fullName'] as $type => $field) {
            $this->api(200, 'PUT', $iris[$type], [$field => 'Corregido'], $admin);
            $data = $this->api(200, 'GET', $iris[$type], null, $admin);
            self::assertSame('Corregido', $data[$field]);
            self::assertSame('pending', $data['status']);
            self::assertStringEndsWith((string) $this->user('author')->getId(), $data['createdBy']);
        }
    }

    public function testWhoProposedSomethingIsNotPublic(): void
    {
        $author = $this->login('author');
        $admin = $this->admin();
        $degree = $this->propose($author)['degree'];
        $this->api(200, 'POST', $degree.'/moderate', ['action' => 'approve'], $admin);

        self::assertArrayHasKey('createdBy', $this->api(200, 'GET', $degree, null, $author));
        self::assertArrayNotHasKey('createdBy', $this->api(200, 'GET', $degree, null, $this->login('other')));
        self::assertArrayNotHasKey('createdBy', $this->api(200, 'GET', $degree));
    }

    public function testSearchEverywhereFindsBySubjectAndUniversityButNeverPendingOnes(): void
    {
        $pair = $this->pair('Elena Prado Vidal');
        $pair->getSubject()->setName('Termodinámica Avanzada');
        $pair->getSubject()->getDegree()->getUniversity()->setName('Universidad del Páramo')->setAcronym('UPAR');
        $this->em->flush();
        $names = fn (string $query): array => array_column($this->api(200, 'GET', '/api/professors/search?'.$query)['member'], 'fullName');

        foreach (['termodinamica', 'paramo', 'upar', 'elena prado'] as $text) {
            self::assertSame(['Elena Prado Vidal'], $names('q='.$text), $text);
        }
        self::assertSame([], $names('name=termodinamica'), 'Por nombre no mira las asignaturas.');

        $this->fresh($pair)->setStatus(CatalogStatus::Pending);
        $this->em->flush();
        self::assertSame([], $names('q=termodinamica'));
        self::assertSame(['Elena Prado Vidal'], $names('q=elena prado'));
    }

    public function testEveryoneSeesOnlyTheirOwnPendingProposals(): void
    {
        $degree = $this->pair()->getSubject()->getDegree();
        $degreeIri = '/api/degrees/'.$degree->getId();
        $author = $this->login('autora');
        $this->api(201, 'POST', '/api/professors', ['fullName' => 'Docente Propuesta'], $author);
        $subject = $this->api(201, 'POST', '/api/subjects', ['name' => 'Asignatura Propuesta', 'year' => 1, 'degree' => $degreeIri], $author)['id'];

        $mine = $this->api(200, 'GET', '/api/me/proposals', null, $author)['member'];
        self::assertSame([['professor', 'Docente Propuesta', ''], ['subject', 'Asignatura Propuesta', 'Grado de Pruebas']], array_map(static fn (array $p): array => [$p['type'], $p['name'], $p['context']], $mine));
        self::assertSame([], $this->api(200, 'GET', '/api/me/proposals', null, $this->login('otra'))['member']);
        $this->api(401, 'GET', '/api/me/proposals');

        $this->api(200, 'POST', '/api/subjects/'.$subject.'/moderate', ['action' => 'approve'], $this->admin());
        self::assertSame(['professor'], array_column($this->api(200, 'GET', '/api/me/proposals', null, $author)['member'], 'type'));
    }

    public function testADegreeOrSubjectThatAlreadyExistsCannotBeProposedAgain(): void
    {
        $subject = $this->pair()->getSubject();
        $degree = $subject->getDegree();
        $degreeIri = '/api/degrees/'.$degree->getId();
        $universityIri = '/api/universities/'.$degree->getUniversity()->getId();
        $elsewhere = '/api/universities/'.$this->university('Otra universidad')->getId();

        foreach ([$this->login('alumna'), $this->admin()] as $token) {
            $this->api(409, 'POST', '/api/degrees', ['name' => ' GRADO de pruebás ', 'university' => $universityIri], $token);
            $this->api(409, 'POST', '/api/subjects', ['name' => 'asignatura de pruebas', 'year' => 1, 'degree' => $degreeIri], $token);
        }
        $this->api(201, 'POST', '/api/degrees', ['name' => 'Grado de Pruebas', 'university' => $elsewhere], $token);
    }
}
