<?php

namespace App\Tests\Api;

use ApiPlatform\Symfony\Bundle\Test\ApiTestCase;
use App\Entity\Degree;
use App\Entity\Professor;
use App\Entity\ProfessorSubject;
use App\Entity\Review;
use App\Entity\Subject;
use App\Entity\University;
use App\Entity\User;
use App\Enum\ProfessorStatus;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Test de integración real sobre /api/reviews/{id}: comprueba que el DTO de
 * salida nunca expone el email del autor ni una hora exacta, solo la fecha
 * a día (ver App\ApiResource\ReviewOutput y App\State\ReviewOutputProvider).
 */
final class ReviewApiTest extends ApiTestCase
{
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
        // Published a propósito (Sprint 4, I4.4): la visibilidad de una
        // Review está encadenada al status de su Professor, sin esto el GET
        // que este test ejercita devolvería 404.
        $professor->setFullName('Profesor de Pruebas')->setStatus(ProfessorStatus::Published);
        $em->persist($professor);

        $professorSubject = new ProfessorSubject();
        $professorSubject->setProfessor($professor)->setSubject($subject);
        $em->persist($professorSubject);

        return $professorSubject;
    }

    public function testGetReviewExposesOnlyUsernameAndDayGranularDate(): void
    {
        $client = self::createClient();

        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);

        $author = new User();
        $author->setEmail('review-author@uni.example')->setUsername('review-author')->setPassword('irrelevant-hash');
        $em->persist($author);

        $professorSubject = $this->persistProfessorSubject($em, 'uni-review-get.example');

        $review = new Review();
        $review->setUser($author)
            ->setProfessorSubject($professorSubject)
            ->setAcademicYear(2025)
            ->setScoreGlobal(8)
            ->setScoreEase(7)
            ->setScoreLearning(9)
            ->setDescription('Buena asignatura.')
            ->setTips('Estudia con tiempo.');
        $em->persist($review);
        $em->flush();

        $response = $client->request('GET', '/api/reviews/'.$review->getId(), [
            'headers' => ['Accept' => 'application/ld+json'],
        ]);

        self::assertResponseIsSuccessful();

        $data = $response->toArray();

        self::assertSame('review-author', $data['username']);
        self::assertSame(8, $data['scoreGlobal']);
        self::assertArrayNotHasKey('email', $data);
        self::assertStringNotContainsString('review-author@uni.example', $response->getContent());

        // Fecha a día (Y-m-d), nunca con hora exacta.
        self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $data['date']);
    }
}
