<?php

namespace App\Tests\Entity;

use App\Entity\Degree;
use App\Entity\Professor;
use App\Entity\ProfessorSubject;
use App\Entity\Review;
use App\Entity\Subject;
use App\Entity\University;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Sprint 3 (I3.3): los mutadores de agregado de Professor (addReviewScore/
 * applyReviewScoreDelta/removeReviewScore), llamados por ReviewProcessor/
 * ReviewDeleteProcessor en create/edit/soft-delete, deben dejar
 * sumScoreGlobal/reviewCount/globalRatingCache exactos frente a una consulta
 * de control hecha a mano con SQL crudo y WHERE deleted_at IS NULL explícito
 * — no se apoya en el SoftDeleteFilter de Doctrine, que no aplica a SQL
 * crudo en absoluto.
 */
final class ReviewAggregateTest extends KernelTestCase
{
    private function newReview(EntityManagerInterface $em, User $user, ProfessorSubject $ps, int $score): Review
    {
        $review = new Review();
        $review->setUser($user)->setProfessorSubject($ps)->setAcademicYear(2025)
            ->setScoreGlobal($score)->setScoreEase($score)->setScoreLearning($score)
            ->setDescription('—')->setTips('—');
        $em->persist($review);

        return $review;
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function controlAggregate(EntityManagerInterface $em, Professor $professor): array
    {
        $row = $em->getConnection()->fetchAssociative(
            'SELECT COUNT(*) AS count, COALESCE(SUM(r.score_global), 0) AS sum
             FROM review r
             JOIN professor_subject ps ON ps.id = r.professor_subject_id
             WHERE ps.professor_id = :professorId AND r.deleted_at IS NULL',
            ['professorId' => (string) $professor->getId()],
        );

        self::assertIsArray($row);

        return [(int) $row['count'], (int) $row['sum']];
    }

    public function testAggregateMatchesControlQueryAcrossCreateEditAndSoftDelete(): void
    {
        self::bootKernel();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);

        $university = new University();
        $university->setName('Universidad de Pruebas')->setAcronym('UDP')->setEmailDomain('uni-aggregate.example');
        $em->persist($university);

        $degree = new Degree();
        $degree->setName('Grado de Pruebas')->setUniversity($university);
        $em->persist($degree);

        $subject = new Subject();
        $subject->setName('Asignatura de Pruebas')->setYear(1)->setDegree($degree);
        $em->persist($subject);

        $professor = new Professor();
        $professor->setFullName('Profesor de Pruebas');
        $em->persist($professor);

        $ps = new ProfessorSubject();
        $ps->setProfessor($professor)->setSubject($subject);
        $em->persist($ps);

        // Tres usuarios distintos: el constraint único [user, professorSubject]
        // (I3.1) impide que un mismo usuario tenga más de una reseña sobre la
        // misma pareja profesor+asignatura, así que tres altas reales
        // necesitan tres autores distintos.
        $author1 = new User();
        $author1->setEmail('aggregate-author-1@uni.example')->setUsername('aggregate-author-1')->setPassword('irrelevant-hash');
        $em->persist($author1);

        $author2 = new User();
        $author2->setEmail('aggregate-author-2@uni.example')->setUsername('aggregate-author-2')->setPassword('irrelevant-hash');
        $em->persist($author2);

        $author3 = new User();
        $author3->setEmail('aggregate-author-3@uni.example')->setUsername('aggregate-author-3')->setPassword('irrelevant-hash');
        $em->persist($author3);

        // Tres altas, como haría ReviewProcessor::createOrCooldown en el
        // camino "none found -> create".
        $r1 = $this->newReview($em, $author1, $ps, 8);
        $professor->addReviewScore(8);

        $r2 = $this->newReview($em, $author2, $ps, 6);
        $professor->addReviewScore(6);

        $r3 = $this->newReview($em, $author3, $ps, 10);
        $professor->addReviewScore(10);

        $em->flush();

        self::assertSame(3, $professor->getReviewCount());
        self::assertSame(24, $professor->getSumScoreGlobal());
        self::assertEqualsWithDelta(8.0, $professor->getGlobalRatingCache(), 0.001);
        self::assertSame([3, 24], $this->controlAggregate($em, $professor));

        // Edición de r2 (6 -> 9), como ReviewProcessor::update.
        $r2->setScoreGlobal(9);
        $professor->applyReviewScoreDelta(9 - 6);
        $em->flush();

        self::assertSame(3, $professor->getReviewCount());
        self::assertSame(27, $professor->getSumScoreGlobal());
        self::assertEqualsWithDelta(9.0, $professor->getGlobalRatingCache(), 0.001);
        self::assertSame([3, 27], $this->controlAggregate($em, $professor));

        // Soft-delete de r3, como ReviewDeleteProcessor.
        $professor->removeReviewScore($r3->getScoreGlobal());
        $r3->setDeletedAt(new \DateTime());
        $em->flush();

        self::assertSame(2, $professor->getReviewCount());
        self::assertSame(17, $professor->getSumScoreGlobal());
        self::assertEqualsWithDelta(8.5, $professor->getGlobalRatingCache(), 0.001);
        self::assertSame([2, 17], $this->controlAggregate($em, $professor));

        // r1 sigue intacta y activa.
        self::assertSame(8, $r1->getScoreGlobal());
        self::assertNull($r1->getDeletedAt());
    }
}
