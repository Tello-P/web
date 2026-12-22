<?php

namespace App\Tests\Api;

use ApiPlatform\Symfony\Bundle\Test\Client;
use App\Entity\Degree;
use App\Entity\Professor;
use App\Entity\ProfessorSubject;
use App\Entity\Review;
use App\Entity\Subject;
use App\Entity\University;
use App\Entity\User;
use App\Enum\ProfessorStatus;
use App\Service\AcademicYear;
use App\Service\ReportFlag;
use App\Service\ReviewAggregate;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/** Docentes con reseñas ya escritas, sin pasar por la API. Llamar a boot() en setUp(). */
trait BuildsReviews
{
    use AuthenticatesUser;

    private Client $client;
    private EntityManagerInterface $em;
    private University $university;
    private Degree $degree;
    private int $sequence = 0;

    /** @var list<string> */
    private array $reportedIds = [];

    private function boot(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em = $em;

        $this->university = (new University())->setName('Universidad de Reseñas')->setAcronym('UDR')->setEmailDomain('resenas.example');
        $this->degree = (new Degree())->setName('Grado de Reseñas')->setUniversity($this->university);
        $this->em->persist($this->university);
        $this->em->persist($this->degree);
        $this->em->flush();

        // Sustituye ReportFlag: llevan aviso los ids de $reportedIds, sean del
        // tipo que sean. Hay que ponerlo antes de la primera petición.
        $flag = $this->createStub(ReportFlag::class);
        $flag->method('reportedIds')->willReturnCallback(
            fn (string $type, array $asked): array => array_values(array_intersect($asked, $this->reportedIds)),
        );
        self::getContainer()->set(ReportFlag::class, $flag);
    }

    /**
     * call() vacía el EntityManager: lo creado antes hay que volver a leerlo.
     *
     * @template T of University|Degree|Professor
     *
     * @param T $entity
     *
     * @return T
     */
    private function attached(University|Degree|Professor $entity): University|Degree|Professor
    {
        return $this->em->contains($entity) ? $entity : $this->em->find($entity::class, $entity->getId()) ?? self::fail('Ya no existe.');
    }

    private function professor(string $name = 'Ada Prueba', ProfessorStatus $status = ProfessorStatus::Published): Professor
    {
        $professor = (new Professor())->setFullName($name)->setStatus($status);
        $this->em->persist($professor);

        return $professor;
    }

    /**
     * @param list<int> $scores una reseña por nota global
     */
    private function pair(Professor $professor, array $scores = [], string $subjectName = 'Álgebra'): ProfessorSubject
    {
        $subject = (new Subject())->setName($subjectName)->setYear(1)->setDegree($this->attached($this->degree));
        $pair = (new ProfessorSubject())->setProfessor($this->attached($professor))->setSubject($subject);
        $this->em->persist($subject);
        $this->em->persist($pair);
        foreach ($scores as $score) {
            $this->review($pair, $score);
        }
        $this->em->flush();

        return $pair;
    }

    private function review(ProfessorSubject $pair, int $score = 7): Review
    {
        $n = ++$this->sequence;
        $author = (new User())->setEmail("autor-$n@resenas.example")->setUsername("alias-$n")->setPassword('x')->setVerified(true);
        $this->em->persist($author);

        $review = (new Review())->setUser($author)->setProfessorSubject($pair)
            ->setScoreGlobal($score)->setScoreDifficulty(5)->setScoreWorkload(5)->setAcademicYear(AcademicYear::current());
        $this->em->persist($review);
        (new ReviewAggregate())->addIfCounts($review);

        return $review;
    }

    /**
     * @return list<Review>
     */
    private function reviewsOf(ProfessorSubject $pair): array
    {
        return $this->em->getRepository(Review::class)->findBy(['professorSubject' => $pair], ['id' => 'ASC']);
    }

    private function login(string $name, string $role = 'ROLE_USER', bool $sameUniversity = true): string
    {
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        return $this->jwtFor($this->client, $this->em, $hasher, $name.'@resenas.example', [$role], $sameUniversity ? $this->attached($this->university) : null);
    }

    /**
     * @param array<string, mixed>|null $body
     */
    private function call(string $method, string $url, ?string $token = null, ?array $body = null): ResponseInterface
    {
        // Como en producción: cada petición lee de la base.
        $this->em->clear();

        $options = ['headers' => ['Content-Type' => 'application/ld+json']];
        if (null !== $token) {
            $options['auth_bearer'] = $token;
        }
        if (null !== $body) {
            $options['body'] = json_encode($body, \JSON_THROW_ON_ERROR);
        }

        $response = $this->client->request($method, $url, $options);
        $response->getStatusCode();

        return $response;
    }

    /**
     * @return array<string, mixed>
     */
    private function json(string $url, ?string $token = null): array
    {
        $response = $this->call('GET', $url, $token);
        self::assertSame(200, $response->getStatusCode(), $url);

        return $response->toArray();
    }

    /**
     * @param array<string, mixed> $overrides null quita el campo
     *
     * @return array<string, mixed>
     */
    private function reviewBody(ProfessorSubject $pair, array $overrides = []): array
    {
        return array_filter([
            'professorSubject' => '/api/professor_subjects/'.$pair->getId(),
            'scoreGlobal' => 8,
            'scoreDifficulty' => 6,
            'scoreWorkload' => 4,
            'academicYear' => AcademicYear::current(),
            'attested' => true,
            ...$overrides,
        ], static fn (mixed $v): bool => null !== $v);
    }
}
