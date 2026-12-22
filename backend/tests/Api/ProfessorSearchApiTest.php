<?php

namespace App\Tests\Api;

use ApiPlatform\Symfony\Bundle\Test\ApiTestCase;
use App\Entity\Professor;
use App\Enum\ProfessorStatus;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Sprint 4 (I4.3): GET /professors/search?name=..., detección de duplicados
 * vía pg_trgm sobre el índice GIN creado en Sprint 2 (Version20260618101940).
 * No filtra por status a propósito: un Rejected es la señal más fuerte de
 * "esto ya se intentó crear".
 */
final class ProfessorSearchApiTest extends ApiTestCase
{
    use AuthenticatesUser;

    protected static ?bool $alwaysBootKernel = true;

    public function testSimilarNameAppearsOrderedBySimilarity(): void
    {
        $client = self::createClient();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);

        $exact = new Professor();
        $exact->setFullName('María José Pérez García')->setStatus(ProfessorStatus::Published);
        $em->persist($exact);

        $similar = new Professor();
        $similar->setFullName('Maria Jose Perez Garcia')->setStatus(ProfessorStatus::Published);
        $em->persist($similar);

        $unrelated = new Professor();
        $unrelated->setFullName('Roberto Sánchez Núñez')->setStatus(ProfessorStatus::Published);
        $em->persist($unrelated);

        $em->flush();

        $response = $client->request('GET', '/api/professors/search', [
            'query' => ['name' => 'María José Pérez García'],
            'headers' => ['Accept' => 'application/ld+json'],
        ]);
        self::assertResponseIsSuccessful();

        $results = $response->toArray()['member'] ?? $response->toArray();
        self::assertNotEmpty($results);
        self::assertSame((string) $exact->getId(), $results[0]['id']);

        $ids = array_column($results, 'id');
        self::assertNotContains((string) $unrelated->getId(), $ids);
    }

    public function testNoMatchesReturnsEmptyList(): void
    {
        $client = self::createClient();

        $response = $client->request('GET', '/api/professors/search', [
            'query' => ['name' => 'Zzzzqqqxxxnonexistent'],
            'headers' => ['Accept' => 'application/ld+json'],
        ]);
        self::assertResponseIsSuccessful();

        $results = $response->toArray()['member'] ?? $response->toArray();
        self::assertEmpty($results);
    }

    public function testMissingOrBlankNameReturnsEmptyListWithoutError(): void
    {
        $client = self::createClient();

        $client->request('GET', '/api/professors/search', ['headers' => ['Accept' => 'application/ld+json']]);
        self::assertResponseIsSuccessful();

        $response = $client->request('GET', '/api/professors/search', [
            'query' => ['name' => '   '],
            'headers' => ['Accept' => 'application/ld+json'],
        ]);
        self::assertResponseIsSuccessful();
        $results = $response->toArray()['member'] ?? $response->toArray();
        self::assertEmpty($results);
    }

    public function testUnicodeNormalizationMatchesAcrossComposedAndDecomposedForms(): void
    {
        $client = self::createClient();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);

        // Forma decompuesta a propósito (NFD: 'e' + combining acute accent)
        // — Professor::setFullName la normaliza a NFC (compuesta) al guardar.
        $decomposed = "Jose\u{0301} Mart\u{00ED}nez";
        $professor = new Professor();
        $professor->setFullName($decomposed)->setStatus(ProfessorStatus::Published);
        $em->persist($professor);
        $em->flush();

        // Búsqueda en forma compuesta (NFC): solo encuentra el nombre
        // guardado si ProfessorSearchProvider normaliza también su query.
        $response = $client->request('GET', '/api/professors/search', [
            'query' => ['name' => 'José Martínez'],
            'headers' => ['Accept' => 'application/ld+json'],
        ]);
        self::assertResponseIsSuccessful();

        $results = $response->toArray()['member'] ?? $response->toArray();
        $ids = array_column($results, 'id');
        self::assertContains((string) $professor->getId(), $ids);
    }

    public function testOnlyAdminsFindProfessorsThatAreNotPublished(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        foreach (ProfessorStatus::cases() as $status) {
            $professor = new Professor();
            $professor->setFullName('Ximena Quiroga Zubiri')->setStatus($status);
            $em->persist($professor);
        }
        $em->flush();
        $token = $this->jwtFor($client, $em, $hasher, 'search-user@uni.example');
        $adminToken = $this->jwtFor($client, $em, $hasher, 'search-admin@uni.example', ['ROLE_ADMIN']);

        $search = static fn (array $options): array => array_column(
            $client->request('GET', '/api/professors/search?name=Ximena Quiroga', $options)->toArray()['member'],
            'status',
        );

        self::assertSame(['published'], $search([]));
        self::assertEqualsCanonicalizing(['pending', 'published', 'hidden', 'rejected'], $search(['auth_bearer' => $adminToken]));
        self::assertSame(['published'], $search(['auth_bearer' => $token]));
    }
}
