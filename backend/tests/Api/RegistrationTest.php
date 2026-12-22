<?php

namespace App\Tests\Api;

use App\Entity\University;
use App\Entity\UniversityDomain;
use App\Entity\User;
use App\Enum\UniversityDomainKind;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\MailerAssertionsTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Mime\Email;

final class RegistrationTest extends WebTestCase
{
    use MailerAssertionsTrait;

    private function persistUniversity(EntityManagerInterface $em, string $domain, UniversityDomainKind $kind = UniversityDomainKind::Student): University
    {
        $university = new University();
        $university->setName('Universidad de Pruebas');
        $em->persist($university);
        $em->persist((new UniversityDomain())->setUniversity($university)->setDomain($domain)->setKind($kind));
        $em->flush();

        return $university;
    }

    public function testRegisterWithNonUniversityEmailReturns422(): void
    {
        $client = self::createClient();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $this->persistUniversity($em, 'uni-a.example');

        $client->request('POST', '/register', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode([
            'email' => 'student@gmail.com',
            'plainPassword' => 'a-strong-password',
        ], JSON_THROW_ON_ERROR));

        self::assertResponseStatusCodeSame(422);
    }

    public function testRegisterWithValidEmailCreatesUnverifiedUserAndSendsEmail(): void
    {
        $client = self::createClient();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $this->persistUniversity($em, 'uni-b.example');

        $client->request('POST', '/register', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode([
            'email' => 'student@uni-b.example',
            'plainPassword' => 'a-strong-password',
        ], JSON_THROW_ON_ERROR));

        self::assertResponseStatusCodeSame(201);
        self::assertEmailCount(1);

        $user = $em->getRepository(User::class)->findOneBy(['email' => 'student@uni-b.example']);
        self::assertNotNull($user);
        self::assertFalse($user->isVerified());
        self::assertSame('Universidad de Pruebas', $user->getUniversity()?->getName());
    }

    public function testVerifyEmailWithValidTokenActivatesAccount(): void
    {
        $client = self::createClient();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);

        $user = new User();
        $user->setEmail('verify-ok@uni-c.example')->setPassword('hash');
        $token = $user->issueVerificationToken();
        $em->persist($user);
        $em->flush();

        $client->request('POST', '/verify-email', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode([
            'token' => $token,
        ], JSON_THROW_ON_ERROR));

        self::assertResponseIsSuccessful();

        $em->refresh($user);
        self::assertTrue($user->isVerified());
    }

    public function testVerifyEmailWithInvalidTokenReturns400(): void
    {
        $client = self::createClient();

        $client->request('POST', '/verify-email', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode([
            'token' => 'does-not-exist',
        ], JSON_THROW_ON_ERROR));

        self::assertResponseStatusCodeSame(400);
    }

    public function testRegisteringAnActiveEmailLooksLikeANormalSignupAndWarnsItsOwner(): void
    {
        $client = self::createClient();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $this->persistUniversity($em, 'uni-dup.example');
        $owner = new User();
        $owner->setEmail('ana@uni-dup.example')->setPassword('hash-original')->setVerified(true);
        $em->persist($owner);
        $em->flush();

        $this->register($client, 'Ana@Uni-Dup.example');

        self::assertResponseStatusCodeSame(201);
        self::assertSame('{"verificationSent":true}', $client->getResponse()->getContent());
        self::assertEmailCount(1);
        $message = self::getMailerMessage();
        self::assertNotNull($message);
        self::assertEmailTextBodyContains($message, 'ya tiene cuenta');
        self::assertEmailTextBodyNotContains($message, 'verify-email');

        $em->clear();
        $owner = $em->getRepository(User::class)->findOneBy(['email' => 'ana@uni-dup.example']);
        self::assertSame('hash-original', $owner?->getPassword());
    }

    public function testAnUnverifiedAccountCanRegisterAgainAndOnlyTheLastLinkWorks(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $this->persistUniversity($em, 'uni-again.example');

        $tokens = [];
        foreach (['luis@uni-again.example', 'LUIS@uni-again.example'] as $email) {
            $this->register($client, $email);
            self::assertResponseStatusCodeSame(201);
            self::assertSame('{"verificationSent":true}', $client->getResponse()->getContent());
            $message = self::getMailerMessage();
            self::assertInstanceOf(Email::class, $message);
            self::assertSame(1, preg_match('/token=(\S+)/', (string) $message->getTextBody(), $match));
            $tokens[] = urldecode($match[1] ?? '');
        }

        foreach ([[$tokens[0], 400], [$tokens[1], 200]] as [$token, $status]) {
            $client->request('POST', '/verify-email', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['token' => $token], JSON_THROW_ON_ERROR));
            self::assertResponseStatusCodeSame($status);
        }

        $em->clear();
        $users = $em->getRepository(User::class)->findBy(['email' => 'luis@uni-again.example']);
        self::assertCount(1, $users);
        self::assertSame('Universidad de Pruebas', $users[0]->getUniversity()?->getName());
    }

    public function testStudentAndAlumniDomainsRegisterAndStaffIsSentElsewhere(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $this->persistUniversity($em, 'alumni.uni-kind.example', UniversityDomainKind::Alumni);
        $this->persistUniversity($em, 'uni-kind.example', UniversityDomainKind::Staff);

        $this->register($client, 'antigua@alumni.uni-kind.example');
        self::assertResponseStatusCodeSame(201);

        // La respuesta depende solo del dominio: tener cuenta no la cambia.
        $em->persist((new User())->setEmail('conocido@uni-kind.example')->setPassword('hash')->setVerified(true));
        $em->flush();
        $answers = [];
        foreach (['conocido@uni-kind.example', 'nadie@uni-kind.example'] as $email) {
            $this->register($client, $email);
            self::assertResponseStatusCodeSame(422);
            self::assertEmailCount(0);
            $answers[] = (string) $client->getResponse()->getContent();
        }
        self::assertSame($answers[0], $answers[1]);
        self::assertStringContainsString('Para docentes', $answers[0]);
    }

    private function register(KernelBrowser $client, string $email): void
    {
        $client->request('POST', '/register', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode([
            'email' => $email,
            'plainPassword' => 'a-strong-password',
        ], JSON_THROW_ON_ERROR));
    }
}
