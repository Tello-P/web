<?php

namespace App\Tests\Api;

use ApiPlatform\Symfony\Bundle\Test\ApiTestCase;
use App\Entity\User;

/**
 * "Útil": un interruptor por publicId. ReviewLike no tiene ApiResource propio
 * para que no se pueda listar quién marcó qué. Lo que pasa con las reseñas que
 * no son públicas está en PublicReviewApiTest.
 */
final class ReviewLikeApiTest extends ApiTestCase
{
    use BuildsReviews;

    protected static ?bool $alwaysBootKernel = true;

    private string $url;

    protected function setUp(): void
    {
        $this->boot();
        $pair = $this->pair($this->professor(), [5, 5, 5, 5, 5]);
        $this->url = '/api/reviews/'.$this->reviewsOf($pair)[0]->getPublicId();
    }

    public function testTogglingFlipsStateAndExposesOnlyThat(): void
    {
        $token = $this->login('lector');

        foreach ([true, false, true] as $expected) {
            $data = $this->call('POST', $this->url.'/like', $token)->toArray();
            self::assertSame($expected, $data['liked']);
            self::assertSame(['liked'], array_values(array_filter(array_keys($data), static fn (string $k): bool => !str_starts_with($k, '@'))));
            self::assertSame($expected ? 1 : 0, $this->json($this->url)['likeCount']);
        }
    }

    public function testAnonymousCannotToggle(): void
    {
        self::assertSame(401, $this->call('POST', $this->url.'/like')->getStatusCode());
    }

    public function testNoEndpointListsLikes(): void
    {
        self::assertSame(404, $this->call('GET', '/api/review_likes', $this->login('lector'))->getStatusCode());
    }

    public function testOwnReviewCannotBeMarkedAsUseful(): void
    {
        $token = $this->login('autora');
        $pair = $this->pair($this->professor('Otra Docente'), [5, 5, 5, 5, 5]);
        $own = $this->reviewsOf($pair)[0];
        $own->setUser($this->em->getRepository(User::class)->findOneBy(['email' => 'autora@resenas.example']) ?? self::fail());
        $this->em->flush();

        self::assertSame(403, $this->call('POST', '/api/reviews/'.$own->getPublicId().'/like', $token)->getStatusCode());
    }
}
