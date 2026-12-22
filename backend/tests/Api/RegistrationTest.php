<?php

namespace App\Tests\Api;

use App\Entity\University;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\MailerAssertionsTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Mime\Email;

final class RegistrationTest extends WebTestCase
{
    use MailerAssertionsTrait;

    private function persistUniversity(EntityManagerInterface $em, string $domain): University
    {
        $university = new University();
        $university->setName('Universidad de Pruebas')->setEmailDomain($domain);
        $em->persist($university);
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
            'username' => 'student1',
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
            'username' => 'student-b',
            'plainPassword' => 'a-strong-password',
        ], JSON_THROW_ON_ERROR));

        self::assertResponseStatusCodeSame(201);
        self::assertEmailCount(1);

        $user = $em->getRepository(User::class)->findOneBy(['email' => 'student@uni-b.example']);
        self::assertNotNull($user);
        self::assertFalse($user->isVerified());
    }

    public function testVerifyEmailWithValidTokenActivatesAccount(): void
    {
        $client = self::createClient();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);

        $user = new User();
        $user->setEmail('verify-ok@uni-c.example')->setUsername('verify-ok')->setPassword('hash');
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
        $owner->setEmail('ana@uni-dup.example')->setUsername('ana')->setPassword('hash-original')->setVerified(true);
        $em->persist($owner);
        $em->flush();

        $this->register($client, 'ana@uni-dup.example', 'otra-ana');

        self::assertResponseStatusCodeSame(201);
        self::assertSame('{"username":"otra-ana"}', $client->getResponse()->getContent());
        self::assertEmailCount(1);
        $message = self::getMailerMessage();
        self::assertNotNull($message);
        self::assertEmailTextBodyContains($message, 'ya tiene cuenta');
        self::assertEmailTextBodyNotContains($message, 'verify-email');

        $em->clear();
        $owner = $em->getRepository(User::class)->findOneBy(['email' => 'ana@uni-dup.example']);
        self::assertSame('ana', $owner?->getUsername());
        self::assertSame('hash-original', $owner->getPassword());
    }

    public function testAnUnverifiedAccountCanRegisterAgainAndOnlyTheLastLinkWorks(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $this->persistUniversity($em, 'uni-again.example');

        $tokens = [];
        foreach (['primero', 'segundo'] as $username) {
            $this->register($client, 'luis@uni-again.example', $username);
            self::assertResponseStatusCodeSame(201);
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
        self::assertSame('segundo', $users[0]->getUsername());
    }

    public function testATakenOrInvalidAliasReturns422(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $this->persistUniversity($em, 'uni-alias.example');

        $this->register($client, 'uno@uni-alias.example', 'cogido');
        self::assertResponseStatusCodeSame(201);

        foreach (['cogido', 'con espacios', str_repeat('a', 31)] as $username) {
            $this->register($client, 'dos@uni-alias.example', $username);
            self::assertResponseStatusCodeSame(422);
            self::assertStringContainsString('"username"', (string) $client->getResponse()->getContent());
        }
    }

    private function register(KernelBrowser $client, string $email, string $username): void
    {
        $client->request('POST', '/register', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode([
            'email' => $email,
            'username' => $username,
            'plainPassword' => 'a-strong-password',
        ], JSON_THROW_ON_ERROR));
    }
}
