<?php

namespace App\Tests\Api;

use ApiPlatform\Symfony\Bundle\Test\ApiTestCase;
use App\Entity\ReviewTag;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Catálogo de tags (Sprint 5, I5.3). El rediseño del modelo de reseña
 * (Version20260625000001) eliminó la relación Review–ReviewTag y su tabla
 * pivot: las reseñas ya no llevan tags, así que los tests que comprobaban el
 * enganche de un tag y el 409 al borrar uno en uso se fueron con ella.
 *
 * Lo que sigue vivo —y por tanto lo que se prueba aquí— es el catálogo en sí:
 * CRUD restringido a ROLE_ADMIN y ocultación de los desactivados al público
 * (ReviewTagVisibilityExtension).
 */
final class ReviewTagApiTest extends ApiTestCase
{
    use AuthenticatesUser;

    protected static ?bool $alwaysBootKernel = true;

    public function testRoleUserCannotCreateTag(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $token = $this->jwtFor($client, $em, $hasher, 'tag-user@uni.example');

        $client->request('POST', '/api/review_tags', [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode(['name' => 'no-deberia-crearse'], \JSON_THROW_ON_ERROR),
        ]);

        self::assertResponseStatusCodeSame(403);
    }

    public function testAdminCanCreateAndDeactivateTag(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $adminToken = $this->jwtFor($client, $em, $hasher, 'tag-admin@uni.example', ['ROLE_ADMIN']);
        $name = 'corrige-duro-'.uniqid();

        $created = $client->request('POST', '/api/review_tags', [
            'auth_bearer' => $adminToken,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode(['name' => $name], \JSON_THROW_ON_ERROR),
        ]);
        self::assertResponseStatusCodeSame(201);
        self::assertTrue($created->toArray()['active']);

        $updated = $client->request('PUT', '/api/review_tags/'.$created->toArray()['id'], [
            'auth_bearer' => $adminToken,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode(['name' => $name, 'active' => false], \JSON_THROW_ON_ERROR),
        ]);
        self::assertResponseIsSuccessful();
        self::assertFalse($updated->toArray()['active']);
    }

    public function testDeactivatedTagIsHiddenFromPublicCollection(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);

        $active = new ReviewTag();
        $active->setName('activo-'.uniqid())->setActive(true);
        $em->persist($active);

        $retired = new ReviewTag();
        $retired->setName('retirado-'.uniqid())->setActive(false);
        $em->persist($retired);
        $em->flush();

        $response = $client->request('GET', '/api/review_tags');
        self::assertResponseIsSuccessful();

        $names = array_column($response->toArray()['member'], 'name');
        self::assertContains($active->getName(), $names);
        self::assertNotContains($retired->getName(), $names, 'Un tag retirado no debe ofrecerse al público.');
    }
}
