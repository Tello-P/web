<?php

namespace App\Tests\Api;

use ApiPlatform\Symfony\Bundle\Test\ApiTestCase;
use App\Entity\ProfessorSubject;

/** Réplica del docente: texto plano que solo publica, cambia o quita un administrador. */
final class ProfessorReplyApiTest extends ApiTestCase
{
    use BuildsReviews;

    protected static ?bool $alwaysBootKernel = true;

    private ProfessorSubject $target;
    private string $url;

    protected function setUp(): void
    {
        $this->boot();
        $this->target = $this->pair($this->professor(), [5]);
        $this->url = '/api/admin/professor_subjects/'.$this->target->getId().'/reply';
    }

    /**
     * @return array<string, mixed>|null
     */
    private function publicReply(): ?array
    {
        return $this->json('/api/professors/'.$this->target->getProfessor()->getId().'/summary')['subjects'][0]['reply'];
    }

    public function testAdminPublishesReplacesAndDeletes(): void
    {
        $admin = $this->login('jefa', 'ROLE_ADMIN');

        $response = $this->call('PUT', $this->url, $admin, ['text' => "  Este curso cambia la evaluación: 5 < 6 & \"ya\".\r\nGracias.  "]);
        self::assertSame(200, $response->getStatusCode());
        $expected = ['text' => "Este curso cambia la evaluación: 5 < 6 & \"ya\".\nGracias.", 'date' => date('Y-m-d')];
        self::assertSame($expected, array_intersect_key($response->toArray(), $expected));
        self::assertSame($expected, $this->publicReply(), 'Se ve aunque haya menos de 5 reseñas, y solo texto y día.');

        $stored = $this->em->find(ProfessorSubject::class, $this->target->getId());
        self::assertSame('jefa@resenas.example', $stored?->getReplyPublishedBy()?->getEmail());
        self::assertStringNotContainsString((string) $stored->getReplyPublishedBy()->getId(), $response->getContent());

        $this->call('PUT', $this->url, $admin, ['text' => 'Otra.']);
        self::assertSame('Otra.', $this->publicReply()['text'] ?? null);

        self::assertSame(204, $this->call('DELETE', $this->url, $admin)->getStatusCode());
        self::assertNull($this->publicReply());
        $stored = $this->em->find(ProfessorSubject::class, $this->target->getId());
        self::assertSame(1, $stored?->getReviewCount(), 'Quitar la réplica no toca la pareja.');
        self::assertNull($stored->getReplyPublishedBy());
    }

    public function testNobodyElseCanWriteIt(): void
    {
        $student = $this->login('curioso');
        foreach (['PUT', 'DELETE'] as $method) {
            self::assertSame(401, $this->call($method, $this->url, null, ['text' => 'Hola'])->getStatusCode());
            self::assertSame(403, $this->call($method, $this->url, $student, ['text' => 'Hola'])->getStatusCode());
        }
        self::assertNull($this->publicReply());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidTexts(): iterable
    {
        yield 'vacío' => [''];
        yield 'solo espacios' => ["  \n "];
        yield 'demasiado largo' => [str_repeat('ñ', 1001)];
        yield 'etiqueta' => ['Hola <b>negrita</b>'];
        yield 'script' => ['<script>alert(1)</script>'];
        yield 'comentario HTML' => ['<!-- x -->'];
        yield 'carácter de control' => ["Hola\x07"];
        yield 'invierte la dirección del texto' => ["Hola\u{202E}"];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidTexts')]
    public function testOnlyPlainTextUpToAThousandCharacters(string $text): void
    {
        self::assertSame(422, $this->call('PUT', $this->url, $this->login('jefa', 'ROLE_ADMIN'), ['text' => $text])->getStatusCode());
        self::assertNull($this->publicReply());
    }

    public function testAThousandCharactersFitAndUnknownPairIs404(): void
    {
        $admin = $this->login('jefa', 'ROLE_ADMIN');

        self::assertSame(200, $this->call('PUT', $this->url, $admin, ['text' => str_repeat('ñ', 1000)])->getStatusCode());
        self::assertSame(404, $this->call('PUT', '/api/admin/professor_subjects/01900000-0000-7000-8000-000000000000/reply', $admin, ['text' => 'Hola'])->getStatusCode());
    }
}
