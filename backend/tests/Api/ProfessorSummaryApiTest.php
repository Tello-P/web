<?php

namespace App\Tests\Api;

use ApiPlatform\Symfony\Bundle\Test\ApiTestCase;
use App\Entity\Degree;
use App\Entity\ProfessorSubject;
use App\Entity\ReviewTag;
use App\Entity\Subject;
use App\Enum\Attendance;
use App\Enum\CatalogStatus;
use App\Enum\ProfessorStatus;
use App\Enum\ReviewStatus;
use App\Service\AcademicYear;

/**
 * Cifras públicas (resumen, "rating" de la ficha, del listado y del buscador):
 * ninguna deja ver, ni restando, las de una pareja con menos de 5 reseñas.
 */
final class ProfessorSummaryApiTest extends ApiTestCase
{
    use BuildsReviews;

    protected static ?bool $alwaysBootKernel = true;

    protected function setUp(): void
    {
        $this->boot();
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(ProfessorSubject $pair, ?string $token = null): array
    {
        return $this->json('/api/professors/'.$pair->getProfessor()->getId().'/summary', $token);
    }

    /**
     * El "rating" en los tres sitios donde sale, comprobando que coinciden.
     *
     * @return array<string, mixed>|null
     */
    private function rating(ProfessorSubject $pair, ?string $token = null): ?array
    {
        $id = (string) $pair->getProfessor()->getId();
        $item = $this->json('/api/professors/'.$id, $token)['rating'] ?? null;

        $lists = [
            '/api/professors',
            '/api/professors?professorSubjects.subject.degree.university='.$this->university->getId(),
            '/api/professors/search?name='.rawurlencode($pair->getProfessor()->getFullName()),
        ];
        foreach ($lists as $url) {
            $rows = array_column($this->json($url, $token)['member'], null, 'id');
            self::assertArrayHasKey($id, $rows, $url);
            self::assertSame($item, $rows[$id]['rating'] ?? null, $url);
        }

        return $item;
    }

    public function testFiguresOfAPublishedPair(): void
    {
        $tag = (new ReviewTag())->setName('Ejemplos aplicados '.uniqid());
        $this->em->persist($tag);
        $pair = $this->pair($this->professor(), [7, 8, 8, 9, 10, 2]);
        $reviews = $this->reviewsOf($pair);
        foreach ($reviews as $i => $review) {
            $review->setExplainsWell([true, true, true, false, null, null][$i])
                ->setAttendance([Attendance::Essential, Attendance::Counts, Attendance::Counts, Attendance::Optional, null, null][$i]);
        }
        $reviews[0]->setAcademicYear(AcademicYear::current() - 2)->setTags([$tag]);
        $reviews[1]->setTags([$tag]);
        $this->em->flush();

        $data = $this->summary($pair);
        self::assertSame(5, $data['minReviews']);
        self::assertFalse($data['reported']);
        self::assertSame(6, $data['overall']['reviewCount']);
        self::assertSame(['average' => 7.3, 'distribution' => [0, 1, 0, 0, 0, 0, 1, 2, 1, 1]], $data['overall']['scores']['global']);

        $subject = $data['subjects'][0];
        self::assertSame([
            'professorSubject', 'subject', 'degree', 'university', 'reported', 'reviewCount', 'missing', 'published',
            'scores', 'questions', 'attendance', 'tags', 'academicYears', 'reply',
        ], array_keys($subject));
        self::assertSame('/api/professor_subjects/'.$pair->getId(), $subject['professorSubject']);
        self::assertSame(['id' => (string) $pair->getSubject()->getId(), 'name' => 'Álgebra', 'year' => 1], $subject['subject']);
        self::assertSame(['id' => (string) $this->degree->getId(), 'name' => 'Grado de Reseñas'], $subject['degree']);
        self::assertSame(['id' => (string) $this->university->getId(), 'name' => 'Universidad de Reseñas', 'acronym' => 'UDR'], $subject['university']);
        self::assertSame([6, 0, true], [$subject['reviewCount'], $subject['missing'], $subject['published']]);
        self::assertSame($data['overall']['scores'], $subject['scores']);
        self::assertSame(['average' => 5, 'distribution' => [0, 0, 0, 0, 6, 0, 0, 0, 0, 0]], $subject['scores']['difficulty']);
        self::assertCount(10, $subject['questions']);
        self::assertContains(['key' => 'explainsWell', 'yes' => 3, 'no' => 1], $subject['questions']);
        self::assertContains(['key' => 'examIsTest', 'yes' => 0, 'no' => 0], $subject['questions']);
        self::assertSame(['essential' => 1, 'counts' => 2, 'optional' => 1], $subject['attendance']);
        self::assertSame([['id' => (string) $tag->getId(), 'name' => $tag->getName(), 'count' => 2]], $subject['tags']);
        self::assertSame(['from' => AcademicYear::current() - 2, 'to' => AcademicYear::current()], $subject['academicYears']);
        self::assertNull($subject['reply']);

        self::assertSame(['average' => 7.3, 'reviewCount' => 6], $this->rating($pair));
    }

    /** Todo lo que se dice de una pareja con menos de 5: cuántas hay y cuántas faltan. */
    public function testBelowFiveOnlyTheCountIsPublic(): void
    {
        $pair = $this->pair($this->professor(), [10, 10, 10, 10]);
        $tag = (new ReviewTag())->setName('Delatora '.uniqid());
        $this->em->persist($tag);
        $this->reviewsOf($pair)[0]->setTags([$tag])->setExplainsWell(true)->setAttendance(Attendance::Counts);
        $this->em->flush();

        foreach ([null, $this->login('curioso'), $this->login('jefa', 'ROLE_ADMIN')] as $token) {
            $data = $this->summary($pair, $token);
            self::assertArrayHasKey('overall', $data, 'null se envía, no se omite.');
            self::assertNull($data['overall']);
            $subject = $data['subjects'][0];
            self::assertSame([4, 1, false], [$subject['reviewCount'], $subject['missing'], $subject['published']]);
            foreach (['scores', 'questions', 'attendance', 'tags', 'academicYears', 'reply'] as $key) {
                self::assertArrayHasKey($key, $subject);
                self::assertNull($subject[$key], $key);
            }
            self::assertNull($this->rating($pair, $token));
        }
    }

    public function testSubtractingSubjectsFromOverallGivesNothing(): void
    {
        $professor = $this->professor();
        $published = $this->pair($professor, [6, 6, 6, 6, 6]);
        $almost = $this->pair($professor, [1, 1, 1, 1], 'Cálculo');
        $single = $this->pair($professor, [10], 'Física');
        $empty = $this->pair($professor, [], 'Química');

        $data = $this->summary($published);
        $subjects = array_column($data['subjects'], null, 'professorSubject');
        self::assertCount(4, $subjects);
        self::assertSame($subjects['/api/professor_subjects/'.$published->getId()]['scores'], $data['overall']['scores']);
        self::assertSame(5, $data['overall']['reviewCount']);
        self::assertSame(['average' => 6, 'reviewCount' => 5], $this->rating($published));
        foreach ([[$almost, 4], [$single, 1], [$empty, 0]] as [$pair, $count]) {
            $subject = $subjects['/api/professor_subjects/'.$pair->getId()];
            self::assertSame([$count, 5 - $count, null], [$subject['reviewCount'], $subject['missing'], $subject['scores']]);
        }

        // Con dos publicadas, la general es la suma exacta de lo que ya se ve.
        $second = $this->pair($professor, [8, 8, 8, 8, 8], 'Óptica');
        $data = $this->summary($second);
        $sum = array_fill(0, 10, 0);
        foreach ($data['subjects'] as $subject) {
            foreach ($subject['scores']['global']['distribution'] ?? [] as $i => $n) {
                $sum[$i] += $n;
            }
        }
        self::assertSame($sum, $data['overall']['scores']['global']['distribution']);
        self::assertSame(['average' => 7, 'reviewCount' => 10], $this->rating($second));
    }

    public function testHiddenDeletedAndBannedReviewsNeverCount(): void
    {
        $pair = $this->pair($this->professor(), [5, 5, 5, 5, 5, 10, 10, 10]);
        $reviews = $this->reviewsOf($pair);
        $admin = $this->login('jefa', 'ROLE_ADMIN');

        $this->call('POST', '/api/reviews/'.$reviews[5]->getId().'/moderate', $admin, ['action' => 'hide']);
        self::assertResponseIsSuccessful();
        $this->call('DELETE', '/api/reviews/'.$reviews[6]->getId(), $admin);
        self::assertResponseIsSuccessful();
        $this->call('POST', '/api/users/'.$reviews[7]->getUser()->getId().'/ban', $admin, ['action' => 'ban']);
        self::assertResponseIsSuccessful();

        $data = $this->summary($pair);
        self::assertSame([0, 0, 0, 0, 5, 0, 0, 0, 0, 0], $data['overall']['scores']['global']['distribution']);
        self::assertSame(5, $data['subjects'][0]['reviewCount']);
        self::assertSame(['average' => 5, 'reviewCount' => 5], $this->rating($pair));

        // Una menos y la pareja deja de enseñar cifras.
        $this->call('POST', '/api/reviews/'.$reviews[0]->getId().'/moderate', $admin, ['action' => 'hide']);
        self::assertNull($this->summary($pair)['overall']);
        self::assertSame(4, $this->summary($pair)['subjects'][0]['reviewCount']);
        self::assertNull($this->rating($pair));
    }

    public function testAStaleAggregateDoesNotOpenTheSummary(): void
    {
        $pair = $this->pair($this->professor(), [9, 9, 9, 9, 9]);
        $this->reviewsOf($pair)[0]->setStatus(ReviewStatus::Hidden);
        $this->em->flush();

        self::assertNull($this->summary($pair)['overall']);
        self::assertSame(4, $this->summary($pair)['subjects'][0]['reviewCount']);
    }

    public function testOnlyPublishedProfessorsHaveSummaryAndRating(): void
    {
        $admin = $this->login('jefa', 'ROLE_ADMIN');
        foreach ([ProfessorStatus::Pending, ProfessorStatus::Hidden, ProfessorStatus::Rejected] as $status) {
            $pair = $this->pair($this->professor('Oculto '.$status->name, $status), [5, 5, 5, 5, 5]);
            foreach ([null, $admin] as $token) {
                self::assertSame(404, $this->call('GET', '/api/professors/'.$pair->getProfessor()->getId().'/summary', $token)->getStatusCode());
            }
            self::assertNull($this->rating($pair, $admin));
        }
        self::assertSame(404, $this->call('GET', '/api/professors/no-es-un-id/summary')->getStatusCode());
    }

    /** El agregado interno no sale por ninguna ruta, ni se puede escribir. */
    public function testRawAggregatesAreNeitherReadableNorWritable(): void
    {
        $professor = $this->professor();
        $pair = $this->pair($professor, [9, 9]);
        $student = $this->login('curioso');

        foreach (['/api/professor_subjects/'.$pair->getId(), '/api/professor_subjects?professor='.$professor->getId(), '/api/professors/'.$professor->getId(), '/api/professors', '/api/professors/search?name=Ada', '/api/subjects', '/api/degrees'] as $url) {
            foreach ([null, $student] as $token) {
                $body = $this->call('GET', $url, $token)->getContent();
                self::assertDoesNotMatchRegularExpression('/reviewCount|sumScore|globalRating|publicFigures|reply/i', $body, $url);
            }
        }

        $subject = $this->pair($professor, [], 'Otra')->getSubject();
        $other = $this->professor('Beto Prueba');
        $this->em->flush();
        $created = $this->call('POST', '/api/professor_subjects', $student, [
            'professor' => '/api/professors/'.$other->getId(), 'subject' => '/api/subjects/'.$subject->getId(),
            'reviewCount' => 99, 'sumScoreGlobal' => 990, 'replyText' => 'Texto colado',
        ]);
        self::assertSame(201, $created->getStatusCode());
        $stored = $this->em->find(ProfessorSubject::class, basename($created->toArray()['@id']));
        self::assertSame([0, 0, null], [$stored?->getReviewCount(), $stored?->getSumScoreGlobal(), $stored?->getReplyText()]);
    }

    public function testListOfProfessorsLoadsAllAggregatesInOneQuery(): void
    {
        foreach (range('A', 'E') as $letter) {
            $this->pair($this->professor('Docente '.$letter), [5, 5, 5, 5, 5]);
        }
        /** @var \Symfony\Bridge\Doctrine\Middleware\Debug\DebugDataHolder $queries */
        $queries = self::getContainer()->get('doctrine.debug_data_holder');
        $this->em->clear();
        $queries->reset();

        self::assertCount(5, array_filter(array_column($this->json('/api/professors')['member'], 'rating')));

        $loads = array_filter($queries->getData()['default'], static fn (array $q): bool => str_contains($q['sql'], 'sum_score_global'));
        self::assertCount(1, $loads);
    }

    public function testReportedNoticeOnlyAddsTheFlag(): void
    {
        $professor = $this->professor();
        $first = $this->pair($professor, [5, 5, 5, 5, 5]);
        $second = $this->pair($professor, [], 'Cálculo');
        $clean = $this->summary($first);
        self::assertSame([false, false, false], [$clean['reported'], ...array_column($clean['subjects'], 'reported')]);

        // Orden de subjects: por nombre, "Cálculo" y "Álgebra" según la base.
        $position = array_search('/api/professor_subjects/'.$second->getId(), array_column($clean['subjects'], 'professorSubject'), true);
        $this->reportedIds = [(string) $second->getSubject()->getId()];
        $flagged = $this->summary($first);
        self::assertFalse($flagged['reported']);
        self::assertTrue($flagged['subjects'][$position]['reported']);
        self::assertFalse($flagged['subjects'][1 - $position]['reported']);
        $flagged['subjects'][$position]['reported'] = false;
        self::assertSame($clean, $flagged, 'El aviso no cambia ninguna cifra.');
    }

    public function testReportedProfessorAndDegree(): void
    {
        $pair = $this->pair($this->professor(), [5, 5]);
        $this->reportedIds = [(string) $pair->getProfessor()->getId(), (string) $this->degree->getId()];

        $data = $this->summary($pair);
        self::assertTrue($data['reported']);
        self::assertTrue($data['subjects'][0]['reported'], 'Por la denuncia del grado.');
    }

    public function testNothingOfAnUnapprovedPairSubjectOrDegreeIsPublic(): void
    {
        $professor = $this->professor('Ada Pendiente');
        $pair = $this->pair($professor, [9, 9, 9, 9, 9], 'Nombre Sin Aprobar');
        $url = '/api/professors/'.$professor->getId();
        $reviewUrl = '/api/reviews/'.$this->reviewsOf($pair)[0]->getPublicId();
        self::assertCount(1, $this->json($url.'/summary')['subjects']);

        foreach ([ProfessorSubject::class => $pair->getId(), Subject::class => $pair->getSubject()->getId(), Degree::class => $this->degree->getId()] as $class => $id) {
            foreach ([CatalogStatus::Pending, CatalogStatus::Rejected] as $status) {
                $this->em->find($class, $id)?->setStatus($status);
                $this->em->flush();
                $this->em->clear();

                $summary = $this->json($url.'/summary');
                self::assertSame([], $summary['subjects']);
                self::assertNull($summary['overall'] ?? null);
                self::assertNull($this->json($url)['rating'] ?? null);
                self::assertSame([], $this->json('/api/reviews?professor='.$professor->getId())['member']);
                self::assertSame(404, $this->call('GET', $reviewUrl)->getStatusCode());
                $search = $this->json('/api/professors/search?name=Ada Pendiente')['member'][0];
                self::assertNull($search['rating'] ?? null);
                self::assertStringNotContainsString('Nombre Sin Aprobar', json_encode([$summary, $search], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE));
            }
            $this->em->find($class, $id)?->setStatus(CatalogStatus::Published);
            $this->em->flush();
            $this->em->clear();
        }
    }
}
