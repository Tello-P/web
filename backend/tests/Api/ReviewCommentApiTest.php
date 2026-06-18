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
 * Sprint 3 (I3.4): comentarios sobre reseñas. Mismo principio de anonimato
 * por ausencia que Review/User: la respuesta lleva authorUsername (una
 * propiedad virtual), nunca el user ni su email.
 */
final class ReviewCommentApiTest extends ApiTestCase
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

    public function testRoleUserCanCommentAndResponseNeverExposesAuthorEmail(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $review = $this->persistReview($em, 'uni-comment-create.example', 'review-author-comment@uni.example');
        $em->flush();

        $token = $this->jwtFor($client, $em, $hasher, 'commenter@uni.example');

        $response = $client->request('POST', '/api/review_comments', [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode([
                'review' => '/api/reviews/'.$review->getId(),
                'content' => 'Totalmente de acuerdo.',
            ], \JSON_THROW_ON_ERROR),
        ]);

        self::assertResponseStatusCodeSame(201);

        $data = $response->toArray();
        self::assertSame('Totalmente de acuerdo.', $data['content']);
        self::assertSame('commenter-uni-example', $data['authorUsername']);
        self::assertArrayNotHasKey('user', $data);
        self::assertStringNotContainsString('commenter@uni.example', $response->getContent(false));
    }

    public function testAnonymousCannotComment(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);

        $review = $this->persistReview($em, 'uni-comment-anon.example', 'review-author-anon@uni.example');
        $em->flush();

        $client->request('POST', '/api/review_comments', [
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode([
                'review' => '/api/reviews/'.$review->getId(),
                'content' => 'No debería poder.',
            ], \JSON_THROW_ON_ERROR),
        ]);
        self::assertResponseStatusCodeSame(401);
    }

    public function testOtherUserCannotEditOrDeleteAnothersComment(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $review = $this->persistReview($em, 'uni-comment-other.example', 'review-author-other@uni.example');
        $em->flush();

        $ownerToken = $this->jwtFor($client, $em, $hasher, 'comment-owner@uni.example');

        $createResponse = $client->request('POST', '/api/review_comments', [
            'auth_bearer' => $ownerToken,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode([
                'review' => '/api/reviews/'.$review->getId(),
                'content' => 'Comentario original.',
            ], \JSON_THROW_ON_ERROR),
        ]);
        $iri = $createResponse->toArray()['@id'];

        $intruderToken = $this->jwtFor($client, $em, $hasher, 'comment-intruder@uni.example');

        $client->request('PUT', $iri, [
            'auth_bearer' => $intruderToken,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode(['content' => 'Suplantado.'], \JSON_THROW_ON_ERROR),
        ]);
        self::assertResponseStatusCodeSame(403);

        $client->request('DELETE', $iri, ['auth_bearer' => $intruderToken]);
        self::assertResponseStatusCodeSame(403);
    }

    public function testOwnerCanEditOwnComment(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $review = $this->persistReview($em, 'uni-comment-owner-edit.example', 'review-author-owner-edit@uni.example');
        $em->flush();

        $token = $this->jwtFor($client, $em, $hasher, 'comment-self-editor@uni.example');

        $createResponse = $client->request('POST', '/api/review_comments', [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode([
                'review' => '/api/reviews/'.$review->getId(),
                'content' => 'Versión original.',
            ], \JSON_THROW_ON_ERROR),
        ]);
        $iri = $createResponse->toArray()['@id'];

        // review se vuelve a enviar aunque el processor lo ignore en Put
        // (ReviewCommentInput lo exige siempre, igual que ReviewInput exige
        // professorSubject incluso en el Put de Review).
        $client->request('PUT', $iri, [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode([
                'review' => '/api/reviews/'.$review->getId(),
                'content' => 'Versión editada.',
            ], \JSON_THROW_ON_ERROR),
        ]);
        self::assertResponseIsSuccessful();
        self::assertJsonContains(['content' => 'Versión editada.']);
    }
}
