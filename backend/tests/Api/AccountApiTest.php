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
use App\Repository\ProfessorRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\MailerAssertionsTrait;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Cambio de contraseña, recuperación y baja de cuenta: las tres cosas que un
 * usuario no podía hacer y que le dejaban sin salida si olvidaba la
 * contraseña o quería irse.
 */
final class AccountApiTest extends ApiTestCase
{
    use AuthenticatesUser;
    use MailerAssertionsTrait;

    protected static ?bool $alwaysBootKernel = true;

    public function testPasswordChangeRequiresTheCurrentOne(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $token = $this->jwtFor($client, $em, $hasher, 'pwd-change@uni.example');

        $client->request('POST', '/password/change', [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/json'],
            'body' => json_encode([
                'currentPassword' => 'la-que-no-es',
                'newPassword' => 'una-contrasena-nueva-larga',
            ], \JSON_THROW_ON_ERROR),
        ]);

        self::assertResponseStatusCodeSame(403, 'Una sesión abierta no debe bastar para cambiar la contraseña.');
    }

    public function testPasswordChangeWorksAndTheNewPasswordLogsIn(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $token = $this->jwtFor($client, $em, $hasher, 'pwd-ok@uni.example');

        $client->request('POST', '/password/change', [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/json'],
            'body' => json_encode([
                'currentPassword' => 'a-strong-password',
                'newPassword' => 'otra-contrasena-bastante-larga',
            ], \JSON_THROW_ON_ERROR),
        ]);
        self::assertResponseStatusCodeSame(204);

        $client->request('POST', '/login', [
            'headers' => ['Content-Type' => 'application/json'],
            'body' => json_encode(['email' => 'pwd-ok@uni.example', 'password' => 'otra-contrasena-bastante-larga'], \JSON_THROW_ON_ERROR),
        ]);
        self::assertResponseIsSuccessful();
    }

    public function testShortPasswordIsRejected(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $token = $this->jwtFor($client, $em, $hasher, 'pwd-short@uni.example');

        $client->request('POST', '/password/change', [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/json'],
            'body' => json_encode([
                'currentPassword' => 'a-strong-password',
                'newPassword' => 'corta123',
            ], \JSON_THROW_ON_ERROR),
        ]);

        self::assertResponseStatusCodeSame(422);
    }

    public function testResetRequestAnswersTheSameForUnknownEmails(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $this->createVerifiedUser($em, $hasher, 'reset-known@uni.example');

        $client->request('POST', '/password/reset-request', [
            'headers' => ['Content-Type' => 'application/json'],
            'body' => json_encode(['email' => 'reset-desconocido@uni.example'], \JSON_THROW_ON_ERROR),
        ]);
        self::assertResponseStatusCodeSame(204);
        self::assertEmailCount(0, 'Una cuenta inexistente no debe generar correo…');

        $client->request('POST', '/password/reset-request', [
            'headers' => ['Content-Type' => 'application/json'],
            'body' => json_encode(['email' => 'reset-known@uni.example'], \JSON_THROW_ON_ERROR),
        ]);
        self::assertResponseStatusCodeSame(204, '…y la respuesta debe ser idéntica en ambos casos.');
        self::assertEmailCount(1);
    }

    public function testResetTokenSetsANewPasswordAndCannotBeReused(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $user = $this->createVerifiedUser($em, $hasher, 'reset-flow@uni.example');
        $token = $user->issuePasswordResetToken();
        $em->flush();

        $body = json_encode(['token' => $token, 'newPassword' => 'contrasena-recuperada-larga'], \JSON_THROW_ON_ERROR);

        $client->request('POST', '/password/reset', [
            'headers' => ['Content-Type' => 'application/json'],
            'body' => $body,
        ]);
        self::assertResponseStatusCodeSame(204);

        $client->request('POST', '/login', [
            'headers' => ['Content-Type' => 'application/json'],
            'body' => json_encode(['email' => 'reset-flow@uni.example', 'password' => 'contrasena-recuperada-larga'], \JSON_THROW_ON_ERROR),
        ]);
        self::assertResponseIsSuccessful();

        // Un solo uso: el token queda consumido.
        $client->request('POST', '/password/reset', [
            'headers' => ['Content-Type' => 'application/json'],
            'body' => $body,
        ]);
        self::assertResponseStatusCodeSame(400);
    }

    public function testAccountDeletionAnonymizesAndRetiresContent(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $university = new University();
        $university->setName('Universidad de Pruebas')->setAcronym('UDP')->setEmailDomain('uni-baja.example');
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

        $token = $this->jwtFor($client, $em, $hasher, 'baja@uni.example');
        /** @var UserRepository $users */
        $users = self::getContainer()->get(UserRepository::class);
        $user = $users->findOneBy(['email' => 'baja@uni.example']);
        self::assertInstanceOf(User::class, $user);

        $review = new Review();
        $review->setUser($user)->setProfessorSubject($ps)
            ->setScoreGlobal(8)->setScoreDifficulty(5)->setScoreWorkload(5)->setScoreExamDifficulty(5);
        $professor->addReviewScore(8);
        $em->persist($review);

        $comment = new ReviewComment();
        $comment->setReview($review)->setUser($user)->setContent('Texto que debe desaparecer.');
        $em->persist($comment);
        $em->flush();

        $userId = (string) $user->getId();
        $professorId = (string) $professor->getId();
        $commentId = (string) $comment->getId();

        $client->request('DELETE', '/api/users/'.$userId, ['auth_bearer' => $token]);
        self::assertResponseStatusCodeSame(204);

        $em->clear();

        /** @var UserRepository $users */
        $users = self::getContainer()->get(UserRepository::class);
        $deleted = $users->find($userId);
        self::assertInstanceOf(User::class, $deleted, 'La fila se conserva para no romper el histórico de moderación.');
        self::assertTrue($deleted->isDeleted());
        self::assertStringNotContainsString('baja@uni.example', $deleted->getEmail());
        self::assertStringStartsWith('cuenta-eliminada', $deleted->getUsername());

        /** @var ProfessorRepository $professors */
        $professors = self::getContainer()->get(ProfessorRepository::class);
        $reloadedProfessor = $professors->find($professorId);
        self::assertInstanceOf(Professor::class, $reloadedProfessor);
        self::assertSame(0, $reloadedProfessor->getReviewCount(), 'Sus reseñas salen de la media.');

        /** @var \App\Repository\ReviewCommentRepository $comments */
        $comments = self::getContainer()->get(\App\Repository\ReviewCommentRepository::class);
        self::assertNull($comments->find($commentId), 'El texto libre se borra de verdad.');
    }

    public function testDeletedAccountCannotLogInAgain(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $token = $this->jwtFor($client, $em, $hasher, 'baja-login@uni.example');
        /** @var UserRepository $users */
        $users = self::getContainer()->get(UserRepository::class);
        $user = $users->findOneBy(['email' => 'baja-login@uni.example']);
        self::assertInstanceOf(User::class, $user);

        $client->request('DELETE', '/api/users/'.$user->getId(), ['auth_bearer' => $token]);
        self::assertResponseStatusCodeSame(204);

        $client->request('POST', '/login', [
            'headers' => ['Content-Type' => 'application/json'],
            'body' => json_encode(['email' => 'baja-login@uni.example', 'password' => 'a-strong-password'], \JSON_THROW_ON_ERROR),
        ]);
        self::assertResponseStatusCodeSame(401);
    }

    public function testOtherUserCannotDeleteSomeoneElsesAccount(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $victim = $this->createVerifiedUser($em, $hasher, 'victima@uni.example');
        $token = $this->jwtFor($client, $em, $hasher, 'atacante@uni.example');

        $client->request('DELETE', '/api/users/'.$victim->getId(), ['auth_bearer' => $token]);

        self::assertResponseStatusCodeSame(403);
    }
}
