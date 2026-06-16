<?php

namespace App\Tests\Entity;

use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Serializer\SerializerInterface;

/**
 * Test de serializer aislado: comprueba que el grupo 'user:read' nunca incluye
 * email ni password, sea cual sea la configuración del recurso API Platform.
 * No sustituye al test de integración sobre el endpoint real (ver tests/Api).
 */
final class UserSerializationTest extends KernelTestCase
{
    public function testUserReadGroupHidesEmailAndPassword(): void
    {
        self::bootKernel();

        $user = new User();
        $user->setEmail('student@uni.example')
            ->setUsername('anon-student')
            ->setPassword('hashed-password-value');

        /** @var SerializerInterface $serializer */
        $serializer = self::getContainer()->get('serializer');

        $json = $serializer->serialize($user, 'json', ['groups' => ['user:read']]);

        self::assertStringContainsString('anon-student', $json);
        self::assertStringNotContainsString('student@uni.example', $json);
        self::assertStringNotContainsString('hashed-password-value', $json);
        self::assertStringNotContainsString('"email"', $json);
        self::assertStringNotContainsString('"password"', $json);
    }
}
