<?php

namespace App\Tests\Api;

use App\Entity\University;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\MailerAssertionsTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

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
}
