<?php

namespace App\Tests\Api;

use ApiPlatform\Symfony\Bundle\Test\ApiTestCase;
use App\Entity\Review;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Test de integración real sobre /api/reviews/{id}: comprueba que el DTO de
 * salida nunca expone el email del autor ni una hora exacta, solo la fecha
 * a día (ver App\ApiResource\ReviewOutput y App\State\ReviewOutputProvider).
 */
final class ReviewApiTest extends ApiTestCase
{
    protected static ?bool $alwaysBootKernel = true;

    public function testGetReviewExposesOnlyUsernameAndDayGranularDate(): void
    {
        $client = self::createClient();

        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);

        $author = new User();
        $author->setEmail('review-author@uni.example')->setUsername('review-author')->setPassword('irrelevant-hash');
        $em->persist($author);

        $review = new Review();
        $review->setUser($author)
            ->setScoreGlobal(8)
            ->setScoreEase(7)
            ->setScoreLearning(9)
            ->setDescription('Buena asignatura.')
            ->setTips('Estudia con tiempo.');
        $em->persist($review);
        $em->flush();

        $response = $client->request('GET', '/api/reviews/'.$review->getId(), [
            'headers' => ['Accept' => 'application/ld+json'],
        ]);

        self::assertResponseIsSuccessful();

        $data = $response->toArray();

        self::assertSame('review-author', $data['username']);
        self::assertSame(8, $data['scoreGlobal']);
        self::assertArrayNotHasKey('email', $data);
        self::assertStringNotContainsString('review-author@uni.example', $response->getContent());

        // Fecha a día (Y-m-d), nunca con hora exacta.
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $data['date']);
    }
}
