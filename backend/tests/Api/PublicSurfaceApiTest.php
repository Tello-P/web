<?php

namespace App\Tests\Api;

use ApiPlatform\Symfony\Bundle\Test\ApiTestCase;
use App\Entity\Professor;
use App\Entity\User;
use App\Enum\ProfessorStatus;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Qué puede leer alguien que solo tiene la URL, sin cuenta. Cubre las dos
 * superficies que estaban abiertas de más: el censo de usuarios y los
 * profesores que la moderación había retirado.
 */
final class PublicSurfaceApiTest extends ApiTestCase
{
    use AuthenticatesUser;

    protected static ?bool $alwaysBootKernel = true;

    public function testAnonymousCannotListUsers(): void
    {
        $client = self::createClient();

        $client->request('GET', '/api/users', ['headers' => ['Accept' => 'application/ld+json']]);

        self::assertResponseStatusCodeSame(401);
    }

    public function testRoleUserCannotListUsersEither(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $token = $this->jwtFor($client, $em, $hasher, 'census@uni.example');

        $client->request('GET', '/api/users', [
            'auth_bearer' => $token,
            'headers' => ['Accept' => 'application/ld+json'],
        ]);

        self::assertResponseStatusCodeSame(403, 'El censo de cuentas es material de administración.');
    }

    public function testAnonymousCannotReadAUserItem(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);

        $user = new User();
        $user->setEmail('anon-probe@uni.example')->setPassword('irrelevant-hash');
        $em->persist($user);
        $em->flush();

        $client->request('GET', '/api/users/'.$user->getId(), ['headers' => ['Accept' => 'application/ld+json']]);

        self::assertResponseStatusCodeSame(401);
    }

    public function testAnonymousCannotOpenARejectedProfessorByDirectLink(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);

        $rejected = new Professor();
        $rejected->setFullName('Profesor Rechazado')->setStatus(ProfessorStatus::Rejected);
        $em->persist($rejected);

        $published = new Professor();
        $published->setFullName('Profesor Publicado')->setStatus(ProfessorStatus::Published);
        $em->persist($published);
        $em->flush();

        $client->request('GET', '/api/professors/'.$rejected->getId(), ['headers' => ['Accept' => 'application/ld+json']]);
        self::assertResponseStatusCodeSame(404, 'Lo que la moderación retira no debe seguir accesible por enlace.');

        $client->request('GET', '/api/professors/'.$published->getId(), ['headers' => ['Accept' => 'application/ld+json']]);
        self::assertResponseIsSuccessful();
    }

    public function testOnlyTheProposerResolvesAPendingProfessor(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $ownToken = $this->jwtFor($client, $em, $hasher, 'contributor@uni.example');
        $otherToken = $this->jwtFor($client, $em, $hasher, 'bystander@uni.example');

        $pending = new Professor();
        $pending->setFullName('Profesor Propuesto')->setStatus(ProfessorStatus::Pending)
            ->setCreatedBy($em->getRepository(User::class)->findOneBy(['email' => 'contributor@uni.example']));
        $em->persist($pending);
        $em->flush();

        $client->request('GET', '/api/professors/'.$pending->getId(), ['auth_bearer' => $ownToken]);
        self::assertResponseIsSuccessful('Quien lo propone debe poder enlazarle asignaturas y reseñas.');

        $client->request('GET', '/api/professors/'.$pending->getId(), ['auth_bearer' => $otherToken]);
        self::assertResponseStatusCodeSame(404);
    }

    public function testReviewCollectionIsCappedEvenIfTheClientAsksForMore(): void
    {
        $client = self::createClient();

        $response = $client->request('GET', '/api/reviews?itemsPerPage=100000', [
            'headers' => ['Accept' => 'application/ld+json'],
        ]);

        self::assertResponseIsSuccessful();
        self::assertLessThanOrEqual(100, \count($response->toArray()['member']));
    }
}
