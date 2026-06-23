<?php

namespace App\Tests\Api;

use ApiPlatform\Symfony\Bundle\Test\ApiTestCase;
use App\Entity\Degree;
use App\Entity\Professor;
use App\Entity\ProfessorSubject;
use App\Entity\Review;
use App\Entity\ReviewTag;
use App\Entity\Subject;
use App\Entity\University;
use App\Enum\ProfessorStatus;
use App\Repository\ProfessorRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Sprint 5 (I5.3): catálogo cerrado de tags. Cubre el orden de validación
 * (un tag inválido/desactivado aborta con 422 sin tocar el agregado de
 * Professor) y que un tag en uso no puede borrarse (FK NO ACTION -> 409).
 */
final class ReviewTagApiTest extends ApiTestCase
{
    use AuthenticatesUser;

    protected static ?bool $alwaysBootKernel = true;

    private function persistProfessorSubject(EntityManagerInterface $em, string $domain): ProfessorSubject
    {
        $university = new University();
        $university->setName('Universidad de Pruebas')->setAcronym('UDP')->setEmailDomain($domain);
        $em->persist($university);

        $degree = new Degree();
        $degree->setName('Grado de Pruebas')->setUniversity($university);
        $em->persist($degree);

        $subject = new Subject();
        $subject->setName('Asignatura de Pruebas')->setYear(1)->setDegree($degree);
        $em->persist($subject);

        $professor = new Professor();
        $professor->setFullName('Profesor de Pruebas')->setStatus(ProfessorStatus::Published);
        $em->persist($professor);

        $professorSubject = new ProfessorSubject();
        $professorSubject->setProfessor($professor)->setSubject($subject);
        $em->persist($professorSubject);

        return $professorSubject;
    }

    /**
     * @param list<string> $tagIds
     */
    private function reviewBody(ProfessorSubject $ps, array $tagIds): string
    {
        return json_encode([
            'professorSubject' => '/api/professor_subjects/'.$ps->getId(),
            'scoreGlobal' => 8,
            'scoreEase' => 7,
            'scoreLearning' => 9,
            'description' => 'Buena asignatura.',
            'tips' => 'Estudia con tiempo.',
            'academicYear' => 2025,
            'tags' => $tagIds,
        ], \JSON_THROW_ON_ERROR);
    }

    public function testCreatingReviewWithUnknownTagIdReturns422WithoutTouchingAggregate(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $ps = $this->persistProfessorSubject($em, 'uni-tag-unknown.example');
        $em->flush();
        $token = $this->jwtFor($client, $em, $hasher, 'tag-unknown@uni.example');

        $client->request('POST', '/api/reviews', [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => $this->reviewBody($ps, ['00000000-0000-0000-0000-000000000000']),
        ]);

        self::assertResponseStatusCodeSame(422);

        $em->clear();
        /** @var ProfessorRepository $professors */
        $professors = self::getContainer()->get(ProfessorRepository::class);
        $professor = $professors->find($ps->getProfessor()->getId());
        self::assertInstanceOf(Professor::class, $professor);
        self::assertSame(0, $professor->getReviewCount());
    }

    public function testCreatingReviewWithInactiveTagReturns422(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $ps = $this->persistProfessorSubject($em, 'uni-tag-inactive.example');

        $tag = new ReviewTag();
        $tag->setName('tag-retirado-'.uniqid())->setActive(false);
        $em->persist($tag);
        $em->flush();

        $token = $this->jwtFor($client, $em, $hasher, 'tag-inactive@uni.example');

        $client->request('POST', '/api/reviews', [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => $this->reviewBody($ps, [(string) $tag->getId()]),
        ]);

        self::assertResponseStatusCodeSame(422);
    }

    public function testCreatingReviewWithValidActiveTagAttachesItAndExposesItsName(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $ps = $this->persistProfessorSubject($em, 'uni-tag-valid.example');

        $tag = new ReviewTag();
        $tag->setName('corrige-duro-'.uniqid())->setActive(true);
        $em->persist($tag);
        $em->flush();

        $token = $this->jwtFor($client, $em, $hasher, 'tag-valid@uni.example');

        $response = $client->request('POST', '/api/reviews', [
            'auth_bearer' => $token,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => $this->reviewBody($ps, [(string) $tag->getId()]),
        ]);

        self::assertResponseStatusCodeSame(201);
        self::assertSame([$tag->getName()], $response->toArray()['tags']);
    }

    public function testDeletingTagReferencedByReviewIsRejectedWith409(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $ps = $this->persistProfessorSubject($em, 'uni-tag-delete.example');

        $tag = new ReviewTag();
        $tag->setName('en-uso-'.uniqid())->setActive(true);
        $em->persist($tag);

        $user = $this->createVerifiedUser($em, $hasher, 'tag-delete@uni.example');

        $review = new Review();
        $review->setUser($user)->setProfessorSubject($ps)->setAcademicYear(2025)
            ->setScoreGlobal(8)->setScoreEase(7)->setScoreLearning(9)
            ->setDescription('—')->setTips('—')
            ->setTags([$tag]);
        $ps->getProfessor()->addReviewScore(8);
        $em->persist($review);
        $em->flush();

        $adminToken = $this->jwtFor($client, $em, $hasher, 'tag-delete-admin@uni.example', ['ROLE_ADMIN']);

        $client->request('DELETE', '/api/review_tags/'.$tag->getId(), [
            'auth_bearer' => $adminToken,
        ]);

        self::assertResponseStatusCodeSame(409);
    }
}
