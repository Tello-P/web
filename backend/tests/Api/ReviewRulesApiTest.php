<?php

namespace App\Tests\Api;

use ApiPlatform\Symfony\Bundle\Test\ApiTestCase;
use App\Entity\University;
use App\Entity\User;
use App\Enum\ProfessorStatus;
use App\Service\AcademicYear;

/** Quién puede reseñar qué, qué campos se admiten y qué leen el autor y la administración. */
final class ReviewRulesApiTest extends ApiTestCase
{
    use BuildsReviews;

    protected static ?bool $alwaysBootKernel = true;

    protected function setUp(): void
    {
        $this->boot();
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidBodies(): iterable
    {
        yield 'sin nota global' => [['scoreGlobal' => null], 'scoreGlobal'];
        yield 'sin dificultad' => [['scoreDifficulty' => null], 'scoreDifficulty'];
        yield 'sin carga' => [['scoreWorkload' => null], 'scoreWorkload'];
        yield 'nota 0' => [['scoreGlobal' => 0], 'scoreGlobal'];
        yield 'nota 11' => [['scoreWorkload' => 11], 'scoreWorkload'];
        yield 'sin curso' => [['academicYear' => null], 'academicYear'];
        yield 'curso futuro' => [['academicYear' => AcademicYear::current() + 1], 'academicYear'];
        yield 'curso demasiado antiguo' => [['academicYear' => AcademicYear::current() - 6], 'academicYear'];
        yield 'sin declarar que la cursó' => [['attested' => null], 'attested'];
        yield 'declara que no' => [['attested' => false], 'attested'];
        yield 'asistencia inventada' => [['attendance' => 'nunca'], 'attendance'];
        yield 'fallos que restan sin decir que es test' => [['wrongAnswerPenalty' => true], 'wrongAnswerPenalty'];
        yield 'fallos que restan sin ser test' => [['examIsTest' => false, 'wrongAnswerPenalty' => false], 'wrongAnswerPenalty'];
    }

    /**
     * @param array<string, mixed> $overrides
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalidBodies')]
    public function testInvalidBodiesAreRejected(array $overrides, string $field): void
    {
        $pair = $this->pair($this->professor());

        $response = $this->call('POST', '/api/reviews', $this->login('autora'), $this->reviewBody($pair, $overrides));

        self::assertSame(422, $response->getStatusCode());
        self::assertSame([$field], array_column($response->toArray(false)['violations'], 'propertyPath'));
    }

    public function testEveryAnswerIsStoredAndReadBackByItsAuthor(): void
    {
        $pair = $this->pair($this->professor());
        $token = $this->login('autora');
        $answers = [
            'scoreGlobal' => 8, 'scoreDifficulty' => 6, 'scoreWorkload' => 4, 'academicYear' => AcademicYear::current() - 5,
            'attendance' => 'essential', 'examIsTest' => true, 'wrongAnswerPenalty' => false, 'hasPartialExams' => true,
            'allowsMaterialInExam' => false, 'sharesSampleExams' => true, 'examMatchesClass' => false, 'explainsWell' => true,
            'accessible' => false, 'gradesQuickly' => true, 'hasRecordedClassesOrOnlineMaterial' => false,
        ];

        $created = $this->call('POST', '/api/reviews', $token, $this->reviewBody($pair, $answers));
        self::assertSame(201, $created->getStatusCode());
        $id = $created->toArray()['id'];

        $own = $this->json('/api/me/reviews', $token)['member'];
        self::assertCount(1, $own);
        self::assertSame($answers, array_intersect_key(array_replace($answers, $own[0]), $answers));
        self::assertSame($id, $own[0]['id']);
        self::assertSame('/api/professor_subjects/'.$pair->getId(), $own[0]['professorSubject']);
        self::assertSame(['id' => (string) $pair->getProfessor()->getId(), 'fullName' => 'Ada Prueba'], $own[0]['professor']);
        self::assertSame(['id' => (string) $pair->getSubject()->getId(), 'name' => 'Álgebra'], $own[0]['subject']);
        self::assertSame('published', $own[0]['status']);
        self::assertSame(date('Y-m-d'), $own[0]['updatedAt']);
        self::assertArrayNotHasKey('author', $own[0]);

        // Lo que no va en el PUT queda sin contestar, no como "no".
        $edited = $this->call('PUT', '/api/reviews/'.$id, $token, $this->reviewBody($pair, ['scoreGlobal' => 3]))->toArray();
        self::assertSame(3, $edited['scoreGlobal']);
        self::assertArrayHasKey('explainsWell', $edited);
        self::assertNull($edited['explainsWell']);
        self::assertNull($edited['attendance']);
    }

    public function testOwnListContainsOnlyOwnReviewsAlsoHiddenOnes(): void
    {
        $pair = $this->pair($this->professor(), [5, 5, 5, 5, 5]);
        $token = $this->login('autora');
        $id = $this->call('POST', '/api/reviews', $token, $this->reviewBody($pair))->toArray()['id'];
        $this->call('POST', '/api/reviews/'.$id.'/moderate', $this->login('jefa', 'ROLE_ADMIN'), ['action' => 'hide']);

        $own = $this->json('/api/me/reviews', $token)['member'];

        self::assertSame([[$id, 'hidden']], array_map(static fn (array $r): array => [$r['id'], $r['status']], $own));
    }

    public function testOnlyOwnUniversityCanBeReviewed(): void
    {
        $pair = $this->pair($this->professor());
        $elsewhere = (new University())->setName('Otra')->setAcronym('OTRA');
        $this->em->persist($elsewhere);
        $this->em->flush();

        $foreign = $this->login('forastera');
        $user = $this->em->getRepository(User::class)->findOneBy(['email' => 'forastera@resenas.example']);
        self::assertInstanceOf(User::class, $user);
        $user->setUniversity($this->em->find(University::class, $elsewhere->getId()));
        $this->em->flush();
        $without = $this->login('sin-universidad', sameUniversity: false);

        foreach ([$foreign, $without] as $token) {
            self::assertSame(403, $this->call('POST', '/api/reviews', $token, $this->reviewBody($pair))->getStatusCode());
        }
        self::assertSame(0, $this->em->find($pair::class, $pair->getId())?->getReviewCount());
    }

    public function testRetiredProfessorsAcceptNoNewReviews(): void
    {
        $token = $this->login('autora');
        foreach ([ProfessorStatus::Hidden, ProfessorStatus::Rejected] as $status) {
            $pair = $this->pair($this->professor(status: $status));
            $response = $this->call('POST', '/api/reviews', $token, $this->reviewBody($pair));
            // El vínculo no se resuelve: como si no existiera.
            self::assertSame(400, $response->getStatusCode());
        }

        // Pendiente: solo quien lo propuso.
        $pending = $this->pair($this->professor(status: ProfessorStatus::Pending));
        self::assertSame(400, $this->call('POST', '/api/reviews', $token, $this->reviewBody($pending))->getStatusCode());
        $this->attached($pending->getProfessor())->setCreatedBy($this->em->getRepository(User::class)->findOneBy(['email' => 'autora@resenas.example']));
        $this->em->flush();
        self::assertSame(201, $this->call('POST', '/api/reviews', $token, $this->reviewBody($pending))->getStatusCode());
    }

    public function testAdminReadsAndModeratesReviewsWithoutSeeingEmails(): void
    {
        $professor = $this->professor();
        $pair = $this->pair($professor, [9, 2]);
        $this->pair($this->professor('Beto Prueba'), [5]);
        $reviews = $this->reviewsOf($pair);
        $admin = $this->login('jefa', 'ROLE_ADMIN');
        $url = '/api/admin/reviews?professor='.$professor->getId();

        $this->call('POST', '/api/reviews/'.$reviews[1]->getId().'/moderate', $admin, ['action' => 'hide']);
        $this->call('POST', '/api/users/'.$reviews[0]->getUser()->getId().'/ban', $admin, ['action' => 'ban']);

        $response = $this->call('GET', $url, $admin);
        $rows = array_column($response->toArray()['member'], null, 'id');
        self::assertCount(2, $rows, 'Solo las de ese docente, aunque ninguna sea pública.');
        self::assertSame('hidden', $rows[(string) $reviews[1]->getId()]['status']);
        self::assertSame(['id' => (string) $reviews[0]->getUser()->getId(), 'reviewCount' => 1, 'isBanned' => true], $rows[(string) $reviews[0]->getId()]['author']);
        self::assertStringNotContainsString('@resenas', $response->getContent());
        self::assertStringNotContainsString('alias-', $response->getContent());

        $restored = $this->call('POST', '/api/reviews/'.$reviews[1]->getId().'/moderate', $admin, ['action' => 'restore']);
        self::assertSame(['published', false], [$restored->toArray()['status'], $restored->toArray()['author']['isBanned']]);
    }

    public function testAdminCannotRewriteAReview(): void
    {
        $pair = $this->pair($this->professor(), [9]);
        $id = $this->reviewsOf($pair)[0]->getId();

        self::assertSame(403, $this->call('PUT', '/api/reviews/'.$id, $this->login('jefa', 'ROLE_ADMIN'), $this->reviewBody($pair))->getStatusCode());
    }
}
