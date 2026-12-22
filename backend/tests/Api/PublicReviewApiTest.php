<?php

namespace App\Tests\Api;

use ApiPlatform\Symfony\Bundle\Test\ApiTestCase;
use App\Entity\ProfessorSubject;
use App\Entity\Review;
use App\Entity\ReviewLike;
use App\Entity\User;
use App\Enum\Attendance;
use App\Enum\ProfessorStatus;
use App\Enum\ReviewStatus;
use App\Service\AcademicYear;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Uid\UuidV4;

/**
 * Lectura pública de reseñas sueltas: solo de parejas con 5 o más que cuentan, y
 * sin nada que diga quién las escribió ni cuándo.
 */
final class PublicReviewApiTest extends ApiTestCase
{
    use BuildsReviews;

    protected static ?bool $alwaysBootKernel = true;

    protected function setUp(): void
    {
        $this->boot();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function list(ProfessorSubject $pair, ?string $token = null, string $extra = ''): array
    {
        return $this->json('/api/reviews?professorSubject='.$pair->getId().$extra, $token)['member'];
    }

    public function testBelowFiveNothingIndividualIsReachable(): void
    {
        $professor = $this->professor();
        $four = $this->pair($professor, [9, 8, 7, 6]);
        $five = $this->pair($professor, [5, 5, 5, 5, 5], 'Cálculo');
        $student = $this->login('curioso');
        $visible = array_map(static fn (Review $r): string => (string) $r->getPublicId(), $this->reviewsOf($five));

        foreach ([null, $student] as $token) {
            self::assertSame([], $this->list($four, $token));

            $byProfessor = $this->json('/api/reviews?professor='.$professor->getId(), $token);
            self::assertSame(5, $byProfessor['totalItems'], 'El total tampoco cuenta las que no se ven.');
            self::assertEqualsCanonicalizing($visible, array_column($byProfessor['member'], 'publicId'));
        }

        $hidden = $this->reviewsOf($four)[0];
        // Con el publicId exacto, y también con el id interno.
        foreach ([$hidden->getPublicId(), $hidden->getId()] as $id) {
            $this->assertUnreachable((string) $id, $student);
        }
    }

    /** Lectura, "Útil" y denuncia: la misma respuesta que un id inventado. */
    private function assertUnreachable(string $id, string $token): void
    {
        $invented = (string) Uuid::v4();
        foreach ([
            fn (string $id) => $this->call('GET', '/api/reviews/'.$id),
            fn (string $id) => $this->call('GET', '/api/reviews/'.$id, $token),
            fn (string $id) => $this->call('POST', '/api/reviews/'.$id.'/like', $token),
            fn (string $id) => $this->call('POST', '/api/reports', $token, ['review' => '/api/reviews/'.$id, 'reason' => 'wrong_data']),
        ] as $request) {
            $real = $request($id);
            $fake = $request($invented);
            self::assertSame(404, $real->getStatusCode());
            self::assertSame(404, $fake->getStatusCode());
            self::assertSame($fake->toArray(false)['detail'], $real->toArray(false)['detail']);
        }
        self::assertSame(0, $this->em->getRepository(ReviewLike::class)->count([]));
    }

    public function testInternalIdNeverWorksInPublicEvenAboveFive(): void
    {
        $pair = $this->pair($this->professor(), [5, 5, 5, 5, 5]);

        $this->assertUnreachable((string) $this->reviewsOf($pair)[0]->getId(), $this->login('curioso'));
    }

    /**
     * @return iterable<string, array{\Closure(Review): Review}>
     */
    public static function waysOfNotCounting(): iterable
    {
        yield 'oculta' => [static fn (Review $r) => $r->setStatus(ReviewStatus::Hidden)];
        yield 'borrada' => [static fn (Review $r) => $r->setDeletedAt(new \DateTime())];
        yield 'autor suspendido' => [static fn (Review $r) => $r->setExcludedFromAggregate(true)];
    }

    /**
     * Seis reseñas: retirar una la quita y deja cinco. Retirar otra deja cuatro y
     * se llevan por delante a todas.
     *
     * @param \Closure(Review): Review $retire
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('waysOfNotCounting')]
    public function testRetiredReviewsNeitherShowNorCountTowardsTheMinimum(\Closure $retire): void
    {
        $pair = $this->pair($this->professor(), [5, 5, 5, 5, 5, 5]);
        [$first, $second, $other] = $this->reviewsOf($pair);

        // Solo cambia la reseña, no el agregado guardado: el mínimo se cuenta de verdad.
        $retire($first);
        $this->em->flush();
        self::assertCount(5, $this->list($pair));
        self::assertNotContains((string) $first->getPublicId(), array_column($this->list($pair), 'publicId'));
        self::assertSame(404, $this->call('GET', '/api/reviews/'.$first->getPublicId())->getStatusCode());
        self::assertSame(200, $this->call('GET', '/api/reviews/'.$other->getPublicId())->getStatusCode());

        $second = $this->em->find(Review::class, $second->getId());
        self::assertNotNull($second);
        $retire($second);
        $this->em->flush();
        self::assertSame([], $this->list($pair));
        self::assertSame(404, $this->call('GET', '/api/reviews/'.$other->getPublicId())->getStatusCode());
    }

    public function testBanningAnAuthorThroughTheApiHidesTheirReviews(): void
    {
        $pair = $this->pair($this->professor(), [5, 5, 5, 5, 5]);
        $review = $this->reviewsOf($pair)[0];

        $response = $this->call('POST', '/api/users/'.$review->getUser()->getId().'/ban', $this->login('jefa', 'ROLE_ADMIN'), ['action' => 'ban']);
        self::assertSame(200, $response->getStatusCode());

        self::assertSame([], $this->list($pair));
    }

    public function testReviewsOfANonPublicProfessorAreNotReachable(): void
    {
        $professor = $this->professor();
        $pair = $this->pair($professor, [5, 5, 5, 5, 5]);
        $publicId = $this->reviewsOf($pair)[0]->getPublicId();
        $admin = $this->login('jefa', 'ROLE_ADMIN');
        self::assertCount(5, $this->list($pair));

        self::assertSame(200, $this->call('POST', '/api/professors/'.$professor->getId().'/moderate', $admin, ['action' => 'hide'])->getStatusCode());
        self::assertSame([], $this->list($pair, $admin));
        self::assertSame(404, $this->call('GET', '/api/reviews/'.$publicId, $admin)->getStatusCode());

        self::assertSame(200, $this->call('POST', '/api/professors/'.$professor->getId().'/moderate', $admin, ['action' => 'restore'])->getStatusCode());
        self::assertCount(5, $this->list($pair));
    }

    public function testExactShapeWithoutAuthorOrDate(): void
    {
        $pair = $this->pair($this->professor(), [5, 5, 5, 5, 5]);
        $review = $this->reviewsOf($pair)[0];
        $review->setAttendance(Attendance::Counts)->setExplainsWell(false);
        $this->em->flush();
        $url = '/api/reviews/'.$review->getPublicId();

        $anonymous = $this->json($url);
        $expected = [
            'publicId' => (string) $review->getPublicId(),
            'professorSubject' => '/api/professor_subjects/'.$pair->getId(),
            'subject' => ['id' => (string) $pair->getSubject()->getId(), 'name' => 'Álgebra'],
            'scoreGlobal' => 5,
            'scoreDifficulty' => 5,
            'scoreWorkload' => 5,
            'academicYear' => AcademicYear::current(),
            'attendance' => 'counts',
            'explainsWell' => false,
            'tags' => [],
            'likeCount' => 0,
            'reported' => false,
        ];
        self::assertSame($expected, self::withoutJsonLd($anonymous));

        $student = $this->json($url, $this->login('curioso'));
        self::assertSame($expected + ['likedByMe' => false, 'mine' => false], self::withoutJsonLd($student));
    }

    public function testBodyAndHeadersLeakNeitherAuthorNorCreationTime(): void
    {
        $professor = $this->professor();
        $pair = $this->pair($professor, [5, 5, 5, 5, 5]);
        $reviews = $this->reviewsOf($pair);
        foreach ($reviews as $i => $review) {
            $this->em->getConnection()->executeStatement(
                'UPDATE review SET created_at = :at, updated_at = :at WHERE id = :id',
                ['at' => sprintf('2024-02-0%d 13:47:0%d', $i + 1, $i), 'id' => (string) $review->getId()],
            );
        }
        $student = $this->login('curioso');

        foreach ([null, $student] as $token) {
            foreach (['/api/reviews?professor='.$professor->getId(), '/api/reviews/'.$reviews[0]->getPublicId(), '/api/professors/'.$professor->getId().'/summary'] as $url) {
                $response = $this->call('GET', $url, $token);
                self::assertSame(200, $response->getStatusCode());
                $headers = $response->getHeaders();
                self::assertArrayNotHasKey('last-modified', $headers);
                // El ETag es un resumen del propio cuerpo: no añade información.
                unset($headers['date']);
                $all = $response->getContent().json_encode($headers, \JSON_THROW_ON_ERROR);

                foreach ($reviews as $review) {
                    self::assertStringNotContainsString((string) $review->getId(), $all);
                    self::assertStringNotContainsString((string) $review->getUser()->getId(), $all);
                }
                self::assertStringNotContainsString('@resenas', $all);
                self::assertStringNotContainsString('2024-02', $all);
                self::assertStringNotContainsString('13:47', $all);
            }
        }
    }

    public function testPublicIdIsRandomAndUnrelatedToTheInternalId(): void
    {
        $pair = $this->pair($this->professor(), [5, 5, 5, 5, 5]);

        foreach ($this->reviewsOf($pair) as $review) {
            self::assertInstanceOf(UuidV4::class, $review->getPublicId());
        }
        foreach ($this->list($pair) as $row) {
            self::assertInstanceOf(UuidV4::class, Uuid::fromString($row['publicId']));
        }
    }

    public function testOrderIsRecentLikesThenYearThenPublicIdNeverCreation(): void
    {
        $pair = $this->pair($this->professor(), [5, 5, 5, 5, 5, 5, 5]);
        $reviews = $this->reviewsOf($pair);
        $reviews[2]->setAcademicYear(AcademicYear::current() - 2);
        $this->like($reviews[2], 2);
        // Un "Útil" antiguo se cuenta, pero no ordena.
        $this->like($reviews[3], 1, '-2 years');
        $reviews[3]->setAcademicYear(AcademicYear::current() - 1);
        $this->em->flush();

        $ties = [$reviews[0], $reviews[1], $reviews[4], $reviews[5], $reviews[6]];
        $tieIds = array_map(static fn (Review $r): string => (string) $r->getPublicId(), $ties);
        sort($tieIds);

        $rows = $this->list($pair);
        self::assertSame([(string) $reviews[2]->getPublicId(), ...$tieIds, (string) $reviews[3]->getPublicId()], array_column($rows, 'publicId'));
        self::assertSame([2, 0, 0, 0, 0, 0, 1], array_column($rows, 'likeCount'));

        $recent = array_column($this->list($pair, extra: '&sort=recent'), 'publicId');
        self::assertSame([...$tieIds, (string) $reviews[3]->getPublicId(), (string) $reviews[2]->getPublicId()], $recent);
    }

    private function like(Review $review, int $times, string $when = 'now'): void
    {
        for ($i = 0; $i < $times; ++$i) {
            $n = ++$this->sequence;
            $user = (new User())->setEmail("fan-$n@resenas.example")->setPassword('x');
            $like = (new ReviewLike())->setReview($review)->setUser($user);
            (new \ReflectionProperty(ReviewLike::class, 'createdAt'))->setValue($like, new \DateTimeImmutable($when));
            $this->em->persist($user);
            $this->em->persist($like);
        }
    }

    public function testReaderSeesTheirOwnReviewAndLikes(): void
    {
        $pair = $this->pair($this->professor(), [5, 5, 5, 5]);
        $token = $this->login('autora');
        $other = (string) $this->reviewsOf($pair)[0]->getPublicId();
        $created = $this->call('POST', '/api/reviews', $token, $this->reviewBody($pair));
        self::assertSame(201, $created->getStatusCode());
        $mine = $created->toArray()['publicId'];

        self::assertTrue($this->call('POST', '/api/reviews/'.$other.'/like', $token)->toArray()['liked']);

        $rows = array_column($this->list($pair, $token), null, 'publicId');
        self::assertSame([$mine], array_keys(array_filter(array_column($rows, 'mine', 'publicId'))));
        self::assertSame([$other], array_keys(array_filter(array_column($rows, 'likedByMe', 'publicId'))));
        self::assertSame(1, $rows[$other]['likeCount']);
    }

    public function testReportingAVisibleReviewDoesNotRevealItsInternalId(): void
    {
        $pair = $this->pair($this->professor(), [5, 5, 5, 5, 5]);
        $review = $this->reviewsOf($pair)[0];

        $response = $this->call('POST', '/api/reports', $this->login('curioso'), ['review' => '/api/reviews/'.$review->getPublicId(), 'reason' => 'wrong_data']);

        self::assertSame(201, $response->getStatusCode());
        self::assertStringNotContainsString((string) $review->getId(), $response->getContent());
    }

    public function testReportedFlagChangesNothingElse(): void
    {
        $pair = $this->pair($this->professor(), [5, 5, 5, 5, 5]);
        $review = $this->reviewsOf($pair)[0];
        $before = $this->list($pair);

        $this->reportedIds = [(string) $review->getId()];
        $after = $this->list($pair);

        self::assertSame([(string) $review->getPublicId()], array_keys(array_filter(array_column($after, 'reported', 'publicId'))));
        $strip = static fn (array $row): array => array_diff_key(self::withoutJsonLd($row), ['reported' => 1]);
        self::assertSame(array_map($strip, $before), array_map($strip, $after));
    }

    public function testListIsPagedAndCapped(): void
    {
        $pair = $this->pair($this->professor(), array_fill(0, 7, 5));

        $first = $this->json('/api/reviews?itemsPerPage=5&professorSubject='.$pair->getId());
        self::assertCount(5, $first['member']);
        self::assertSame(7, $first['totalItems']);
        self::assertStringContainsString('page=2', $first['view']['next']);
        $second = $this->list($pair, null, '&itemsPerPage=5&page=2');
        self::assertCount(2, $second);
        self::assertSame([], array_intersect(array_column($first['member'], 'publicId'), array_column($second, 'publicId')));

        $huge = $this->json('/api/reviews?itemsPerPage=100000&professorSubject='.$pair->getId());
        self::assertCount(7, $huge['member']);

        for ($i = 0; $i < 100; ++$i) {
            $this->review($this->em->find(ProfessorSubject::class, $pair->getId()) ?? self::fail());
        }
        $this->em->flush();
        self::assertCount(100, $this->list($pair, null, '&itemsPerPage=100000'));
    }

    public function testListNeedsAValidFilter(): void
    {
        foreach (['', '?professor=x', '?professorSubject[]=1', '?professor='] as $query) {
            self::assertSame(400, $this->call('GET', '/api/reviews'.$query)->getStatusCode(), $query);
        }
    }

    public function testPrivateListsNeedTheRightAccount(): void
    {
        self::assertSame(401, $this->call('GET', '/api/me/reviews')->getStatusCode());
        self::assertSame(401, $this->call('GET', '/api/admin/reviews?professor='.Uuid::v7())->getStatusCode());
        self::assertSame(403, $this->call('GET', '/api/admin/reviews?professor='.Uuid::v7(), $this->login('curioso'))->getStatusCode());
        self::assertSame(400, $this->call('GET', '/api/admin/reviews', $this->login('jefa', 'ROLE_ADMIN'))->getStatusCode());
    }

    public function testReviewsOfAPendingProfessorAreNotPublic(): void
    {
        $pair = $this->pair($this->professor(status: ProfessorStatus::Pending), [5, 5, 5, 5, 5]);

        self::assertSame([], $this->list($pair, $this->login('curioso')));
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private static function withoutJsonLd(array $row): array
    {
        return array_filter($row, static fn (string $key): bool => !str_starts_with($key, '@'), \ARRAY_FILTER_USE_KEY);
    }
}
