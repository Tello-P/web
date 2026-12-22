<?php

namespace App\Tests\Api;

use ApiPlatform\Symfony\Bundle\Test\ApiTestCase;
use ApiPlatform\Symfony\Bundle\Test\Client;
use App\Entity\Degree;
use App\Entity\Professor;
use App\Entity\ProfessorSubject;
use App\Entity\Review;
use App\Entity\ReviewTag;
use App\Entity\Subject;
use App\Entity\University;
use App\Enum\ProfessorStatus;
use App\Service\AcademicYear;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Etiquetas en las reseñas: solo del catálogo, opcionales, sin repetir, con
 * tope, y con un trato distinto para las retiradas según la reseña ya las
 * llevara o no.
 */
final class ReviewWithTagsApiTest extends ApiTestCase
{
    use AuthenticatesUser;

    protected static ?bool $alwaysBootKernel = true;

    private Client $client;
    private EntityManagerInterface $em;
    private UserPasswordHasherInterface $hasher;
    private ProfessorSubject $professorSubject;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em = $em;
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        $this->hasher = $hasher;

        $university = (new University())->setName('Universidad de Etiquetas')->setAcronym('UDE')->setEmailDomain('etiquetas.example');
        $degree = (new Degree())->setName('Grado de Etiquetas')->setUniversity($university);
        $subject = (new Subject())->setName('Asignatura de Etiquetas')->setYear(1)->setDegree($degree);
        $professor = (new Professor())->setFullName('Profesor de Etiquetas')->setStatus(ProfessorStatus::Published);
        $this->professorSubject = (new ProfessorSubject())->setProfessor($professor)->setSubject($subject);

        foreach ([$university, $degree, $subject, $professor, $this->professorSubject] as $entity) {
            $this->em->persist($entity);
        }
        $this->em->flush();
    }

    private function token(string $email = 'etiquetas@uni.example', string ...$roles): string
    {
        return $this->jwtFor($this->client, $this->em, $this->hasher, $email, array_values($roles) ?: ['ROLE_USER'], $this->em->find(University::class, $this->professorSubject->getSubject()->getDegree()->getUniversity()->getId()));
    }

    private function tag(string $name, bool $active = true): ReviewTag
    {
        $tag = (new ReviewTag())->setName($name.'-'.uniqid())->setActive($active);
        $this->em->persist($tag);
        $this->em->flush();

        return $tag;
    }

    private static function iri(ReviewTag $tag): string
    {
        return '/api/review_tags/'.$tag->getId();
    }

    /**
     * @param array<string, mixed> $body
     */
    private function send(string $method, string $url, string $token, array $body = []): ResponseInterface
    {
        return $this->client->request($method, $url, [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode($body, \JSON_THROW_ON_ERROR),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function body(mixed $tags = null, int $score = 8): array
    {
        $body = [
            'professorSubject' => '/api/professor_subjects/'.$this->professorSubject->getId(),
            'scoreGlobal' => $score,
            'scoreDifficulty' => 7,
            'scoreWorkload' => 6,
            'academicYear' => AcademicYear::current(), 'attested' => true,
        ];

        return null === $tags ? $body : $body + ['tags' => $tags];
    }

    /**
     * @param list<ReviewTag> $tags
     */
    private function createReview(string $token, array $tags): string
    {
        $response = $this->send('POST', '/api/reviews', $token, $this->body(array_map(self::iri(...), $tags)));
        self::assertResponseStatusCodeSame(201);

        return $response->toArray()['id'];
    }

    /**
     * La reseña tal como la lee su autor.
     *
     * @return array<string, mixed>
     */
    private function ownReview(string $token, string $id): array
    {
        foreach ($this->client->request('GET', '/api/me/reviews', ['auth_bearer' => $token])->toArray()['member'] as $review) {
            if ($review['id'] === $id) {
                return $review;
            }
        }

        self::fail('La reseña no está entre las propias.');
    }

    private function assertRejected(ResponseInterface $response, string $message): void
    {
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString($message, $response->toArray(false)['detail']);
    }

    private function reviewCount(): int
    {
        $this->em->clear();
        $pair = $this->em->find(ProfessorSubject::class, $this->professorSubject->getId());
        self::assertNotNull($pair);

        return $pair->getReviewCount();
    }

    public function testCreateWithTagsExposesOnlyIdAndName(): void
    {
        $b = $this->tag('b');
        $a = $this->tag('a');
        $expected = [
            ['id' => (string) $a->getId(), 'name' => $a->getName()],
            ['id' => (string) $b->getId(), 'name' => $b->getName()],
        ];

        $token = $this->token();
        $created = $this->send('POST', '/api/reviews', $token, $this->body([self::iri($b), self::iri($a)]));
        self::assertResponseStatusCodeSame(201);
        self::assertSame($expected, $created->toArray()['tags']);

        $this->em->clear();
        self::assertSame($expected, $this->ownReview($token, $created->toArray()['id'])['tags']);
    }

    public function testTagsAreOptional(): void
    {
        $response = $this->send('POST', '/api/reviews', $this->token(), $this->body());

        self::assertResponseStatusCodeSame(201);
        self::assertSame([], $response->toArray()['tags']);
    }

    public function testPutReplacesTheWholeSet(): void
    {
        [$a, $b, $c] = [$this->tag('a'), $this->tag('b'), $this->tag('c')];
        $token = $this->token();
        $id = $this->createReview($token, [$a, $b]);
        $this->em->clear();

        $edited = $this->send('PUT', '/api/reviews/'.$id, $token, $this->body([self::iri($b), self::iri($c)]));
        self::assertResponseIsSuccessful();
        self::assertSame([$b->getName(), $c->getName()], array_column($edited->toArray()['tags'], 'name'));

        // Igual que el resto de campos opcionales: lo que no va en el PUT se vacía.
        $this->em->clear();
        $emptied = $this->send('PUT', '/api/reviews/'.$id, $token, $this->body());
        self::assertResponseIsSuccessful();
        self::assertSame([], $emptied->toArray()['tags']);
    }

    public function testUnknownTagIsRejectedWithoutTouchingTheAggregate(): void
    {
        $known = self::iri($this->tag('conocida'));
        $unknown = '/api/review_tags/'.Uuid::v7();

        $this->assertRejected(
            $this->send('POST', '/api/reviews', $this->token(), $this->body([$known, $unknown])),
            'no existe en el catálogo',
        );
        self::assertSame(0, $this->reviewCount());
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function notCatalogueIris(): iterable
    {
        yield 'texto libre' => ['es un vago'];
        yield 'iri de otro recurso' => ['/api/professors/01900000-0000-7000-8000-000000000000'];
        yield 'uuid sin iri' => ['01900000-0000-7000-8000-000000000000'];
        yield 'etiqueta embebida' => [['name' => 'inventada']];
        yield 'número' => [7];
        yield 'nulo' => [null];
        yield 'vacío' => [''];
        yield 'mayúsculas' => ['/api/review_tags/01900000-0000-7000-8000-00000000000A'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('notCatalogueIris')]
    public function testOnlyCatalogueIrisAreAccepted(mixed $value): void
    {
        $response = $this->send('POST', '/api/reviews', $this->token(), $this->body([$value]));

        self::assertSame(422, $response->getStatusCode());
        self::assertSame(0, $this->reviewCount());
    }

    public function testTooManyTagsAreRejected(): void
    {
        $iris = [];
        for ($i = 0; $i < 6; ++$i) {
            $iris[] = self::iri($this->tag('t'.$i));
        }
        $token = $this->token();

        $this->assertRejected(
            $this->send('POST', '/api/reviews', $token, $this->body($iris)),
            'Puedes elegir como máximo 5 etiquetas.',
        );

        $this->send('POST', '/api/reviews', $token, $this->body(\array_slice($iris, 0, 5)));
        self::assertResponseStatusCodeSame(201);
    }

    public function testDuplicatedTagsAreRejected(): void
    {
        $iri = self::iri($this->tag('repetida'));

        $this->assertRejected(
            $this->send('POST', '/api/reviews', $this->token(), $this->body([$iri, $iri])),
            'No repitas etiquetas.',
        );
    }

    public function testRetiredTagCannotBeSelected(): void
    {
        $active = $this->tag('activa');
        $retired = $this->tag('retirada', false);
        $token = $this->token();

        $this->assertRejected(
            $this->send('POST', '/api/reviews', $token, $this->body([self::iri($retired)])),
            'está retirada del catálogo',
        );

        // Tampoco al editar una reseña que no la llevaba, y la edición
        // rechazada no cambia ni la nota ni la media.
        $id = $this->createReview($token, [$active]);
        $this->assertRejected(
            $this->send('PUT', '/api/reviews/'.$id, $token, $this->body([self::iri($retired)], 1)),
            'está retirada del catálogo',
        );
        $this->em->clear();
        $review = $this->ownReview($token, $id);
        self::assertSame(8, $review['scoreGlobal']);
        self::assertSame([$active->getName()], array_column($review['tags'], 'name'));
        self::assertSame(1, $this->reviewCount());
    }

    public function testRetiredTagIsKeptOnReviewsThatAlreadyHadIt(): void
    {
        $tag = $this->tag('por-retirar');
        $token = $this->token();
        $id = $this->createReview($token, [$tag]);

        // Retirada por la vía real: el PUT del administrador, con la etiqueta en uso.
        $this->em->clear();
        $this->send('PUT', self::iri($tag), $this->token('etiquetas-admin@uni.example', 'ROLE_ADMIN'), ['name' => $tag->getName(), 'active' => false]);
        self::assertResponseIsSuccessful();
        $this->em->clear();

        $offered = $this->client->request('GET', '/api/review_tags')->toArray()['member'];
        self::assertNotContains($tag->getName(), array_column($offered, 'name'));
        self::assertSame([$tag->getName()], array_column($this->ownReview($token, $id)['tags'], 'name'));

        $edited = $this->send('PUT', '/api/reviews/'.$id, $token, $this->body([self::iri($tag)], 3));
        self::assertResponseIsSuccessful();
        self::assertSame(3, $edited->toArray()['scoreGlobal']);
        self::assertSame([$tag->getName()], array_column($edited->toArray()['tags'], 'name'));

        // Una vez quitada, ya no puede volver.
        $this->send('PUT', '/api/reviews/'.$id, $token, $this->body([]));
        self::assertResponseIsSuccessful();
        $this->em->clear();
        $this->assertRejected($this->send('PUT', '/api/reviews/'.$id, $token, $this->body([self::iri($tag)])), 'está retirada del catálogo');
    }

    public function testListingLoadsTagsOfAllReviewsWithASingleQuery(): void
    {
        [$a, $b] = [$this->tag('a'), $this->tag('b')];
        $expected = [];
        foreach ([[$a], [$a, $b], []] as $i => $tags) {
            $id = $this->createReview($this->token(sprintf('lista-%d@uni.example', $i)), $tags);
            $expected[$id] = array_map(static fn (ReviewTag $t): string => $t->getName(), $tags);
        }
        $admin = $this->token('lista-admin@uni.example', 'ROLE_ADMIN');
        $this->em->clear();

        /** @var \Symfony\Bridge\Doctrine\Middleware\Debug\DebugDataHolder $queries */
        $queries = self::getContainer()->get('doctrine.debug_data_holder');
        $queries->reset();
        $response = $this->client->request('GET', '/api/admin/reviews?professor='.$this->professorSubject->getProfessor()->getId(), ['auth_bearer' => $admin]);

        $actual = [];
        foreach ($response->toArray()['member'] as $review) {
            $actual[$review['id']] = array_column($review['tags'], 'name');
        }
        self::assertEquals($expected, $actual);

        $tagQueries = array_filter($queries->getData()['default'], static fn (array $q): bool => str_contains($q['sql'], 'review_tag_pivot'));
        self::assertCount(1, $tagQueries);
    }

    public function testDeletingATagInUseReturns409(): void
    {
        $used = $this->tag('en-uso');
        $free = $this->tag('libre');
        $id = $this->createReview($this->token(), [$used]);
        $adminToken = $this->token('etiquetas-admin@uni.example', 'ROLE_ADMIN');
        $this->em->clear();

        $this->send('DELETE', self::iri($free), $adminToken);
        self::assertResponseStatusCodeSame(204);

        $this->send('DELETE', self::iri($used), $adminToken);
        self::assertResponseStatusCodeSame(409);

        self::assertSame(1, $this->tagRows($id));
    }

    public function testDeletingReviewOrAccountStillWorksWithTags(): void
    {
        $tag = $this->tag('baja');
        $token = $this->token();

        // Borrada la reseña, se puede publicar otra con la misma etiqueta.
        $first = $this->createReview($token, [$tag]);
        $this->em->clear();
        $this->send('DELETE', '/api/reviews/'.$first, $token);
        self::assertResponseStatusCodeSame(204);
        self::assertSame(0, $this->reviewCount());
        $second = $this->createReview($token, [$tag]);
        self::assertSame(1, $this->reviewCount());

        $review = $this->em->find(Review::class, Uuid::fromString($second));
        self::assertNotNull($review);
        $userId = $review->getUser()->getId();
        $this->em->clear();
        $this->send('DELETE', '/api/users/'.$userId, $token);
        self::assertResponseStatusCodeSame(204);
        self::assertSame(0, $this->reviewCount());
    }

    private function tagRows(string $reviewId): int
    {
        return (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM review_tag_pivot WHERE review_id = :id', ['id' => $reviewId]);
    }
}
