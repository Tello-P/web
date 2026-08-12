<?php

namespace App\Tests\Api;

use ApiPlatform\Symfony\Bundle\Test\ApiTestCase;
use App\Entity\Degree;
use App\Entity\Professor;
use App\Entity\ProfessorSubject;
use App\Entity\Review;
use App\Entity\ReviewComment;
use App\Entity\Subject;
use App\Entity\University;
use App\Entity\User;
use App\Enum\ProfessorStatus;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Los comentarios son el único texto libre público sobre personas con nombre
 * y apellidos. Aquí se cubren las defensas que no tenían: denunciarlos,
 * ocultarlos sin borrarlos y un techo de longitud.
 */
final class ReviewCommentModerationApiTest extends ApiTestCase
{
    use AuthenticatesUser;

    protected static ?bool $alwaysBootKernel = true;

    private function persistComment(EntityManagerInterface $em, User $author, string $domain, string $content = 'Un comentario cualquiera.'): ReviewComment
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
        $professor->setFullName('Profesor de Pruebas')->setStatus(ProfessorStatus::Published);
        $em->persist($professor);

        $ps = new ProfessorSubject();
        $ps->setProfessor($professor)->setSubject($subject);
        $em->persist($ps);

        $review = new Review();
        $review->setUser($author)->setProfessorSubject($ps)
            ->setScoreGlobal(7)->setScoreDifficulty(7)->setScoreWorkload(7)->setScoreExamDifficulty(7);
        $professor->addReviewScore(7);
        $em->persist($review);

        $comment = new ReviewComment();
        $comment->setReview($review)->setUser($author)->setContent($content);
        $em->persist($comment);

        return $comment;
    }

    public function testCommentCanBeReported(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $author = $this->createVerifiedUser($em, $hasher, 'comment-author@uni.example');
        $comment = $this->persistComment($em, $author, 'uni-comment-report.example');
        $em->flush();

        $token = $this->jwtFor($client, $em, $hasher, 'comment-reporter@uni.example');

        $body = json_encode([
            'reviewComment' => '/api/review_comments/'.$comment->getId(),
            'reason' => 'lenguaje_inapropiado',
        ], \JSON_THROW_ON_ERROR);

        $client->request('POST', '/api/reports', [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => $body,
        ]);
        self::assertResponseStatusCodeSame(201);

        // La segunda denuncia idéntica choca con el índice único parcial.
        $client->request('POST', '/api/reports', [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => $body,
        ]);
        self::assertResponseStatusCodeSame(409);
    }

    public function testAdminHidesCommentAndItDisappearsFromPublicListing(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $author = $this->createVerifiedUser($em, $hasher, 'comment-hide-author@uni.example');
        $comment = $this->persistComment($em, $author, 'uni-comment-hide.example', 'Contenido a moderar.');
        $em->flush();

        $adminToken = $this->jwtFor($client, $em, $hasher, 'comment-hide-admin@uni.example', ['ROLE_ADMIN']);

        $client->request('POST', '/api/review_comments/'.$comment->getId().'/moderate', [
            'auth_bearer' => $adminToken,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode(['action' => 'hide'], \JSON_THROW_ON_ERROR),
        ]);
        self::assertResponseIsSuccessful();

        $public = $client->request('GET', '/api/review_comments', ['headers' => ['Accept' => 'application/ld+json']]);
        $contents = array_column($public->toArray()['member'], 'content');
        self::assertNotContains('Contenido a moderar.', $contents);

        // Ocultar es reversible: restaurarlo lo devuelve al listado.
        $client->request('POST', '/api/review_comments/'.$comment->getId().'/moderate', [
            'auth_bearer' => $adminToken,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode(['action' => 'restore'], \JSON_THROW_ON_ERROR),
        ]);
        self::assertResponseIsSuccessful();

        $public = $client->request('GET', '/api/review_comments', ['headers' => ['Accept' => 'application/ld+json']]);
        self::assertContains('Contenido a moderar.', array_column($public->toArray()['member'], 'content'));
    }

    public function testRoleUserCannotModerateComments(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $author = $this->createVerifiedUser($em, $hasher, 'comment-mod-author@uni.example');
        $comment = $this->persistComment($em, $author, 'uni-comment-mod.example');
        $em->flush();

        $token = $this->jwtFor($client, $em, $hasher, 'comment-mod-user@uni.example');

        $client->request('POST', '/api/review_comments/'.$comment->getId().'/moderate', [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode(['action' => 'hide'], \JSON_THROW_ON_ERROR),
        ]);

        self::assertResponseStatusCodeSame(403);
    }

    public function testOverlongCommentIsRejected(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $author = $this->createVerifiedUser($em, $hasher, 'comment-long-author@uni.example');
        $comment = $this->persistComment($em, $author, 'uni-comment-long.example');
        $em->flush();

        $token = $this->jwtFor($client, $em, $hasher, 'comment-long@uni.example');

        $client->request('POST', '/api/review_comments', [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode([
                'review' => '/api/reviews/'.$comment->getReview()->getId(),
                'content' => str_repeat('a', 1001),
            ], \JSON_THROW_ON_ERROR),
        ]);

        self::assertResponseStatusCodeSame(422);
    }
}
