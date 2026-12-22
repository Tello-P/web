<?php

namespace App\Tests\Api;

use ApiPlatform\Symfony\Bundle\Test\ApiTestCase;
use App\Entity\Degree;
use App\Entity\Professor;
use App\Entity\ProfessorSubject;
use App\Entity\Review;
use App\Entity\ReviewComment;
use App\Entity\ReviewTag;
use App\Entity\Subject;
use App\Entity\University;
use App\Enum\DataRequestStatus;
use App\Enum\ProfessorStatus;
use App\Repository\DataRequestRepository;
use App\Repository\ProfessorRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Sprint 5 (I5.2): circuito de derechos RGPD. Cubre el honeypot (sin
 * persistir, respuesta indistinguible), la matriz de transiciones, el
 * bloqueo legal de verificación de identidad antes de resolver, y la
 * supresión real (soft-delete + anonimización + agregado decrementado).
 */
final class DataRequestApiTest extends ApiTestCase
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

    public function testPublicCreationWithoutAuthSucceeds(): void
    {
        $client = self::createClient();

        $response = $client->request('POST', '/api/data_requests', [
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode([
                'type' => 'acceso',
                'requesterName' => 'Juan Pérez',
                'requesterEmail' => 'juan@example.com',
            ], \JSON_THROW_ON_ERROR),
        ]);

        self::assertResponseStatusCodeSame(201);
        self::assertSame('pending', $response->toArray()['status']);
    }

    public function testHoneypotFilledReturnsIdenticalSuccessWithoutPersisting(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);

        $response = $client->request('POST', '/api/data_requests', [
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode([
                'type' => 'acceso',
                'requesterName' => 'Bot',
                'requesterEmail' => 'bot@example.com',
                'honeypot' => 'relleno-por-un-bot',
            ], \JSON_THROW_ON_ERROR),
        ]);

        self::assertResponseStatusCodeSame(201);
        self::assertSame('pending', $response->toArray()['status']);

        /** @var DataRequestRepository $dataRequests */
        $dataRequests = self::getContainer()->get(DataRequestRepository::class);
        self::assertCount(0, $dataRequests->findAll());
    }

    public function testResolveBeforeIdentityVerificationIsBlocked(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $response = $client->request('POST', '/api/data_requests', [
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode([
                'type' => 'rectificacion',
                'requesterName' => 'Ana',
                'requesterEmail' => 'ana@example.com',
            ], \JSON_THROW_ON_ERROR),
        ]);
        $id = $response->toArray()['id'];

        $adminToken = $this->jwtFor($client, $em, $hasher, 'dr-admin-1@uni.example', ['ROLE_ADMIN']);

        $client->request('POST', "/api/data_requests/$id/resolve", [
            'auth_bearer' => $adminToken,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode(['action' => 'move_to_in_review'], \JSON_THROW_ON_ERROR),
        ]);
        self::assertResponseIsSuccessful();

        $client->request('POST', "/api/data_requests/$id/resolve", [
            'auth_bearer' => $adminToken,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode(['action' => 'resolve'], \JSON_THROW_ON_ERROR),
        ]);
        self::assertResponseStatusCodeSame(409);
    }

    public function testTerminalStateRejectsAnyTransition(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $response = $client->request('POST', '/api/data_requests', [
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode(['type' => 'oposicion', 'requesterName' => 'Luis', 'requesterEmail' => 'luis@example.com'], \JSON_THROW_ON_ERROR),
        ]);
        $id = $response->toArray()['id'];

        $adminToken = $this->jwtFor($client, $em, $hasher, 'dr-admin-2@uni.example', ['ROLE_ADMIN']);

        $client->request('POST', "/api/data_requests/$id/resolve", [
            'auth_bearer' => $adminToken,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode(['action' => 'reject'], \JSON_THROW_ON_ERROR),
        ]);
        self::assertResponseIsSuccessful();

        $client->request('POST', "/api/data_requests/$id/resolve", [
            'auth_bearer' => $adminToken,
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode(['action' => 'move_to_in_review'], \JSON_THROW_ON_ERROR),
        ]);
        self::assertResponseStatusCodeSame(409);
    }

    public function testSupresionWithoutProfessorCannotBeResolved(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $response = $client->request('POST', '/api/data_requests', [
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode(['type' => 'supresion', 'requesterName' => 'Marta', 'requesterEmail' => 'marta@example.com'], \JSON_THROW_ON_ERROR),
        ]);
        $id = $response->toArray()['id'];

        $adminToken = $this->jwtFor($client, $em, $hasher, 'dr-admin-3@uni.example', ['ROLE_ADMIN']);

        $client->request('POST', "/api/data_requests/$id/resolve", ['auth_bearer' => $adminToken, 'headers' => ['Content-Type' => 'application/ld+json'], 'body' => json_encode(['action' => 'move_to_in_review'], \JSON_THROW_ON_ERROR)]);
        $client->request('POST', "/api/data_requests/$id/resolve", ['auth_bearer' => $adminToken, 'headers' => ['Content-Type' => 'application/ld+json'], 'body' => json_encode(['action' => 'verify_identity'], \JSON_THROW_ON_ERROR)]);
        self::assertResponseIsSuccessful();

        $client->request('POST', "/api/data_requests/$id/resolve", ['auth_bearer' => $adminToken, 'headers' => ['Content-Type' => 'application/ld+json'], 'body' => json_encode(['action' => 'resolve'], \JSON_THROW_ON_ERROR)]);
        self::assertResponseStatusCodeSame(409);
    }

    public function testFullSupresionFlowAnonymizesAndDecrementsAggregate(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $ps = $this->persistProfessorSubject($em, 'uni-supresion.example');
        $author = $this->createVerifiedUser($em, $hasher, 'supresion-author@uni.example');

        $tag = new ReviewTag();
        $tag->setName('supresion-'.uniqid());
        $em->persist($tag);

        $review = new Review();
        $review->setUser($author)->setProfessorSubject($ps)->setTags([$tag])
            ->setScoreGlobal(7)->setScoreDifficulty(7)->setScoreWorkload(7)->setScoreExamDifficulty(7);
        $ps->getProfessor()->addReviewScore(7);
        $em->persist($review);

        // El texto libre sobre el profesor vive aquí, no en Review: es lo que
        // la supresión tiene que hacer desaparecer.
        $comment = new ReviewComment();
        $comment->setReview($review)->setUser($author)->setContent('Comentario identificable sobre el profesor.');
        $em->persist($comment);
        $em->flush();

        $professorId = (string) $ps->getProfessor()->getId();
        $reviewId = (string) $review->getId();
        $commentId = (string) $comment->getId();

        $response = $client->request('POST', '/api/data_requests', [
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode([
                'type' => 'supresion',
                'requesterName' => 'Profesor de Pruebas',
                'requesterEmail' => 'profesor@uni-supresion.example',
                'professor' => '/api/professors/'.$professorId,
            ], \JSON_THROW_ON_ERROR),
        ]);
        $id = $response->toArray()['id'];

        $adminToken = $this->jwtFor($client, $em, $hasher, 'supresion-admin@uni.example', ['ROLE_ADMIN']);

        $client->request('POST', "/api/data_requests/$id/resolve", ['auth_bearer' => $adminToken, 'headers' => ['Content-Type' => 'application/ld+json'], 'body' => json_encode(['action' => 'move_to_in_review'], \JSON_THROW_ON_ERROR)]);
        $client->request('POST', "/api/data_requests/$id/resolve", ['auth_bearer' => $adminToken, 'headers' => ['Content-Type' => 'application/ld+json'], 'body' => json_encode(['action' => 'verify_identity'], \JSON_THROW_ON_ERROR)]);
        $client->request('POST', "/api/data_requests/$id/resolve", ['auth_bearer' => $adminToken, 'headers' => ['Content-Type' => 'application/ld+json'], 'body' => json_encode(['action' => 'resolve'], \JSON_THROW_ON_ERROR)]);
        self::assertResponseIsSuccessful();

        $em->clear();

        /** @var ProfessorRepository $professors */
        $professors = self::getContainer()->get(ProfessorRepository::class);
        $professor = $professors->find($professorId);
        self::assertInstanceOf(Professor::class, $professor);
        self::assertSame(0, $professor->getReviewCount());
        self::assertSame('Datos suprimidos por solicitud RGPD', $professor->getFullName());

        // SoftDeleteFilter (Sprint 3) excluye deleted_at IS NOT NULL de
        // cualquier find() mientras esté activo para tráfico HTTP — hay que
        // desactivarlo para poder comprobar la propia fila suprimida.
        $em->getFilters()->disable('soft_delete');
        /** @var \App\Repository\ReviewRepository $reviews */
        $reviews = self::getContainer()->get(\App\Repository\ReviewRepository::class);
        $reloadedReview = $reviews->find($reviewId);
        self::assertInstanceOf(Review::class, $reloadedReview);
        self::assertNotNull($reloadedReview->getDeletedAt());

        // Art. 17: el comentario desaparece de verdad (ReviewComment no tiene
        // borrado lógico, y su colección pública no mira el deleted_at de la
        // reseña — dejarlo ahí sería una supresión solo de cara a la galería).
        /** @var \App\Repository\ReviewCommentRepository $comments */
        $comments = self::getContainer()->get(\App\Repository\ReviewCommentRepository::class);
        self::assertNull($comments->find($commentId));

        /** @var DataRequestRepository $dataRequests */
        $dataRequests = self::getContainer()->get(DataRequestRepository::class);
        $reloadedDataRequest = $dataRequests->find($id);
        self::assertInstanceOf(\App\Entity\DataRequest::class, $reloadedDataRequest);
        self::assertSame(DataRequestStatus::Resolved, $reloadedDataRequest->getStatus());
        self::assertNotNull($reloadedDataRequest->getIdentityVerifiedBy());
    }

    public function testAnActionWithoutNoteKeepsThePreviousOne(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);

        $id = $client->request('POST', '/api/data_requests', [
            'headers' => ['Content-Type' => 'application/ld+json'],
            'body' => json_encode(['type' => 'acceso', 'requesterName' => 'Eva', 'requesterEmail' => 'eva@example.com'], \JSON_THROW_ON_ERROR),
        ])->toArray()['id'];
        $adminToken = $this->jwtFor($client, $em, $hasher, 'dr-admin-note@uni.example', ['ROLE_ADMIN']);

        foreach ([['action' => 'move_to_in_review', 'resolutionNote' => 'DNI solicitado'], ['action' => 'verify_identity']] as $body) {
            $response = $client->request('POST', "/api/data_requests/$id/resolve", [
                'auth_bearer' => $adminToken,
                'headers' => ['Content-Type' => 'application/ld+json'],
                'body' => json_encode($body, \JSON_THROW_ON_ERROR),
            ]);
            self::assertResponseIsSuccessful();
        }

        self::assertSame('DNI solicitado', $response->toArray()['resolutionNote']);
    }
}
