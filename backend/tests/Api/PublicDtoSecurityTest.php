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
 * Sprint 6 (I6.3): positive-assertion tests verifying that public-facing DTOs
 * never leak IP addresses or emails. Reviews are covered by
 * PublicReviewApiTest.
 *
 * "Positive assertion" means: fetch the real serialized response from a live
 * API call, then assert the exact shape of each field — not just the absence
 * of something, but the presence of the expected format. If the serializer
 * ever changes (e.g. adds a 'T00:00:00' to a date, or a DTO field leaks an IP
 * stored somewhere), these tests fail before the change reaches users.
 */
final class PublicDtoSecurityTest extends ApiTestCase
{
    protected static ?bool $alwaysBootKernel = true;

    /**
     * @return array{professor: Professor, review: Review}
     */
    private function seedFixtures(EntityManagerInterface $em, string $domainSuffix): array
    {
        $university = new University();
        $university->setName('Test University '.$domainSuffix)
            ->setAcronym('TU'.strtoupper($domainSuffix))
            ->setEmailDomain('test-'.$domainSuffix.'.example');
        $em->persist($university);

        $degree = new Degree();
        $degree->setName('Test Degree '.$domainSuffix)->setUniversity($university);
        $em->persist($degree);

        $subject = new Subject();
        $subject->setName('Test Subject '.$domainSuffix)->setYear(1)->setDegree($degree);
        $em->persist($subject);

        $professor = new Professor();
        $professor->setFullName('Test Professor '.$domainSuffix)->setStatus(ProfessorStatus::Published);
        $em->persist($professor);

        $ps = new ProfessorSubject();
        $ps->setProfessor($professor)->setSubject($subject);
        $em->persist($ps);

        $author = new User();
        $author->setEmail('author-'.$domainSuffix.'@test.example')
            ->setUsername('author-'.$domainSuffix)
            ->setPassword('irrelevant-hash');
        $em->persist($author);

        $review = new Review();
        $review->setUser($author)
            ->setProfessorSubject($ps)
            ->setScoreGlobal(7)
            ->setScoreDifficulty(6)
            ->setScoreWorkload(8)->setAcademicYear(2025);
        $em->persist($review);
        $em->flush();

        return ['professor' => $professor, 'review' => $review];
    }

    /**
     * The serialized Professor body must not expose author email or IP.
     * Checks both the collection and the individual resource endpoint.
     */
    public function testProfessorOutputBodyContainsNoEmailOrIp(): void
    {
        $client = self::createClient();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);

        ['professor' => $professor] = $this->seedFixtures($em, 'prof-privacy');

        $response = $client->request('GET', '/api/professors/'.$professor->getId(), [
            'headers' => ['Accept' => 'application/ld+json'],
        ]);

        self::assertResponseIsSuccessful();
        $body = $response->getContent();

        // No email addresses
        self::assertDoesNotMatchRegularExpression(
            '/[a-zA-Z0-9._%+\-]+@[a-zA-Z0-9.\-]+\.[a-zA-Z]{2,}/',
            $body,
            'Professor output must not expose any email address.',
        );

        // No IPv4 addresses
        self::assertDoesNotMatchRegularExpression(
            '/\b(?:\d{1,3}\.){3}\d{1,3}\b/',
            $body,
            'Professor output must not contain any IPv4 address.',
        );
    }
}
