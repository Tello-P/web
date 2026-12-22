<?php

namespace App\Tests\Api;

use ApiPlatform\Symfony\Bundle\Test\ApiTestCase;
use ApiPlatform\Symfony\Bundle\Test\Client;
use App\Entity\Degree;
use App\Entity\Professor;
use App\Entity\ProfessorSubject;
use App\Entity\Subject;
use App\Entity\University;
use App\Entity\User;
use App\Enum\ProfessorStatus;
use Doctrine\ORM\EntityManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\MailerAssertionsTrait;
use Symfony\Component\Mime\Email;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Datos y peticiones habituales de los tests de catálogo, denuncias y RGPD.
 */
abstract class PilotTestCase extends ApiTestCase
{
    use AuthenticatesUser;
    use MailerAssertionsTrait;

    protected static ?bool $alwaysBootKernel = true;

    protected Client $client;
    protected EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // Un solo kernel: si no, cada petición tendría su propio EntityManager.
        $this->client->disableReboot();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
    }

    /**
     * Pareja publicada con todo su catálogo.
     */
    protected function pair(string $professorName = 'Elena Prado Vidal', ?University $university = null): ProfessorSubject
    {
        $university = null === $university ? $this->university() : $this->fresh($university);
        $degree = (new Degree())->setName('Grado de Pruebas')->setUniversity($university);
        $subject = (new Subject())->setName('Asignatura de Pruebas')->setYear(2)->setDegree($degree);
        $professor = (new Professor())->setFullName($professorName)->setStatus(ProfessorStatus::Published);
        $pair = (new ProfessorSubject())->setProfessor($professor)->setSubject($subject);

        foreach ([$degree, $subject, $professor, $pair] as $entity) {
            $this->em->persist($entity);
        }
        $this->em->flush();

        return $pair;
    }

    protected function university(string $name = 'Universidad de Pruebas'): University
    {
        $university = (new University())->setName($name)->setAcronym('UDP');
        $this->em->persist($university);
        $this->em->flush();

        return $university;
    }

    /**
     * @param list<string> $roles
     */
    protected function login(string $name, array $roles = ['ROLE_USER'], ?University $university = null): string
    {
        $user = $this->createVerifiedUser($this->em, self::getContainer()->get(UserPasswordHasherInterface::class), $name.'@uni.example', $roles);
        $user->setUniversity(null === $university ? null : $this->fresh($university));
        $this->em->flush();

        // Sin pasar por /login: aquí importa quién es, no cómo entra.
        return self::getContainer()->get(JWTTokenManagerInterface::class)->create($user);
    }

    protected function admin(): string
    {
        return $this->login('admin', ['ROLE_ADMIN']);
    }

    protected function user(string $name): User
    {
        $user = $this->em->getRepository(User::class)->findOneBy(['email' => $name.'@uni.example']);
        self::assertInstanceOf(User::class, $user);

        return $user;
    }

    /**
     * La versión actual de una entidad: cada petición vacía el EntityManager, y
     * las que tenía el test se quedan sueltas.
     *
     * @template T of object
     *
     * @param T $entity
     *
     * @return T
     */
    protected function fresh(object $entity): object
    {
        \assert(method_exists($entity, 'getId'));
        $found = $this->em->find($entity::class, $entity->getId());
        self::assertNotNull($found);
        $this->em->refresh($found);

        return $found;
    }

    /**
     * @param array<string, mixed>|null $body
     *
     * @return array<string, mixed>
     *
     * @phpstan-impure
     */
    protected function api(int $expected, string $method, string $path, ?array $body = null, ?string $token = null): array
    {
        $options = ['headers' => ['Accept' => 'application/ld+json', 'Content-Type' => 'application/ld+json']];
        if (null !== $body) {
            $options['body'] = json_encode($body, \JSON_THROW_ON_ERROR);
        }
        if (null !== $token) {
            $options['auth_bearer'] = $token;
        }

        $response = $this->client->request($method, $path, $options);
        self::assertSame($expected, $response->getStatusCode(), $method.' '.$path.': '.substr($response->getContent(false), 0, 600));

        return '' === $response->getContent(false) ? [] : $response->toArray(false);
    }

    /**
     * Correos de la última petición.
     *
     * @return list<array{to: string, subject: string, text: string}>
     */
    protected function mails(): array
    {
        $mails = [];
        foreach (self::getMailerMessages() as $message) {
            self::assertInstanceOf(Email::class, $message);
            $mails[] = [
                'to' => $message->getTo()[0]->getAddress(),
                'subject' => (string) $message->getSubject(),
                'text' => (string) $message->getTextBody(),
            ];
        }

        return $mails;
    }

    /**
     * @return array<string, mixed>|null
     *
     * @phpstan-impure
     */
    protected function queued(string $token, string $type, string $id): ?array
    {
        foreach ($this->api(200, 'GET', '/api/admin/moderation', null, $token)['member'] as $item) {
            if ($type === $item['type'] && $id === $item['id']) {
                return $item;
            }
        }

        return null;
    }
}
