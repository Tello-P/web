<?php

namespace App\Tests\Api;

use ApiPlatform\Symfony\Bundle\Test\ApiTestCase;
use App\Entity\Degree;
use App\Entity\Professor;
use App\Entity\ProfessorSubject;
use App\Entity\Review;
use App\Entity\Subject;
use App\Entity\University;
use App\Entity\User;
use App\Enum\ProfessorStatus;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Sprint 3 (I3.4): toggle de like sobre una reseña. ReviewLike no tiene
 * ningún ApiResource propio (sin GetCollection/Get, ver ReviewLike.php): la
 * única vía de interactuar con los likes es este endpoint, precisamente para
 * que no exista ninguna forma de listar/correlacionar qué usuario dio like a
 * qué reseña.
 */
final class ReviewLikeApiTest extends ApiTestCase
{
    use AuthenticatesUser;

    protected static ?bool $alwaysBootKernel = true;

    private function persistReview(EntityManagerInterface $em, string $domain, string $authorEmail): Review
    {
        $university = new University();
        $university->setName('Universidad de Pruebas')->setAcronym('UDP')->setEmailDomain($domain);
        $em->persist($university);

        $degree = new Degree();
        $degree->setName('Grado de Pruebas')->setUniversity($university);
        $em->persist($degree);

        $subject = new Subject();
        $subject->setName('Asignatura de Pruebas')->setYear(1)->setDegree($degree);
        $em->persist($subject);

        $professor = new Professor();
        // Published a propósito (Sprint 4, I4.4): visibilidad de Review
        // encadenada al status de su Professor.
        $professor->setFullName('Profesor de Pruebas')->setStatus(ProfessorStatus::Published);
        $em->persist($professor);

        $ps = new ProfessorSubject();
        $ps->setProfessor($professor)->setSubject($subject);
        $em->persist($ps);

        $author = new User();
        $author->setEmail($authorEmail)->setUsername(str_replace(['@', '.'], '-', $authorEmail))->setPassword('irrelevant-hash');
        $em->persist($author);

        $review = new Review();
        $review->setUser($author)->setProfessorSubject($ps)->setAcademicYear(2025)
            ->setScoreGlobal(8)->setScoreEase(7)->setScoreLearning(9)
            ->setDescription('Buena asignatura.')->setTips('Estudia con tiempo.');
        $em->persist($review);

        return $review;
    }

    public function testTogglingLikeFlipsStateAcrossConsecutiveCalls(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $review = $this->persistReview($em, 'uni-like-toggle.example', 'review-author-like@uni.example');
        $em->flush();

        $token = $this->jwtFor($client, $em, $hasher, 'liker@uni.example');

        // 1ª llamada: da like.
        $response = $client->request('POST', '/api/reviews/'.$review->getId().'/like', ['auth_bearer' => $token]);
        self::assertResponseIsSuccessful();
        self::assertTrue($response->toArray()['liked']);

        // 2ª llamada, mismo usuario: quita el like.
        $response = $client->request('POST', '/api/reviews/'.$review->getId().'/like', ['auth_bearer' => $token]);
        self::assertResponseIsSuccessful();
        self::assertFalse($response->toArray()['liked']);

        // 3ª llamada: vuelve a darlo.
        $response = $client->request('POST', '/api/reviews/'.$review->getId().'/like', ['auth_bearer' => $token]);
        self::assertResponseIsSuccessful();
        self::assertTrue($response->toArray()['liked']);
    }

    public function testAnonymousCannotToggleLike(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);

        $review = $this->persistReview($em, 'uni-like-anon.example', 'review-author-like-anon@uni.example');
        $em->flush();

        $client->request('POST', '/api/reviews/'.$review->getId().'/like');
        self::assertResponseStatusCodeSame(401);
    }

    public function testNoEndpointListsLikes(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $review = $this->persistReview($em, 'uni-like-no-list.example', 'review-author-like-no-list@uni.example');
        $em->flush();

        $token = $this->jwtFor($client, $em, $hasher, 'liker-no-list@uni.example');
        $client->request('POST', '/api/reviews/'.$review->getId().'/like', ['auth_bearer' => $token]);
        self::assertResponseIsSuccessful();

        // ReviewLike no expone ningún GetCollection/Get: no hay vía para
        // listar quién dio like a qué reseña.
        $client->request('GET', '/api/review_likes', ['auth_bearer' => $token]);
        self::assertResponseStatusCodeSame(404);
    }
}
