<?php

namespace App\Tests\Api;

use App\Entity\DataRequest;
use App\Entity\Professor;
use App\Entity\ProfessorSubject;
use App\Enum\ProfessorStatus;
use App\Repository\DataRequestRepository;
use App\Service\Notifier;
use App\State\ProfessorSubjectProcessor;
use Psr\Log\AbstractLogger;
use Psr\Log\NullLogger;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

/**
 * Oposición, supresión y réplica de un docente: qué deja de existir, qué queda
 * bloqueado y qué se le cuenta a cada uno.
 */
final class ProfessorRightsApiTest extends PilotTestCase
{
    private const NAME = 'Úrsula Quiñones-Roca';
    private const EMAIL = 'ursula.quinones@uni.example';

    /**
     * @param array<string, mixed> $extra
     */
    private function request(string $type, ?ProfessorSubject $pair, array $extra = []): string
    {
        $data = $this->api(201, 'POST', '/api/data_requests', $extra + [
            'subject' => 'professor',
            'type' => $type,
            'requesterName' => self::NAME,
            'requesterEmail' => self::EMAIL,
        ] + (null === $pair ? ['about' => 'Universidad de Pruebas'] : ['professor' => '/api/professors/'.$pair->getProfessor()->getId()]));

        return $data['@id'];
    }

    /** Como si hubiera abierto el enlace del acuse. */
    private function confirm(string $request): void
    {
        $this->em->find(DataRequest::class, basename($request))?->confirmEmail();
        $this->em->flush();
    }

    private function resolve(string $request, string $admin): void
    {
        $this->confirm($request);
        foreach (['move_to_in_review', 'verify_identity', 'resolve'] as $action) {
            $this->api(200, 'POST', $request.'/resolve', ['action' => $action], $admin);
        }
    }

    /** Busca un texto en todas las columnas de todas las tablas. */
    private function databaseContains(string $needle): bool
    {
        $connection = $this->em->getConnection();
        foreach ($connection->createSchemaManager()->listTableNames() as $table) {
            if (false !== $connection->fetchOne(sprintf('SELECT 1 FROM %s t WHERE t::text ILIKE :needle LIMIT 1', $table), ['needle' => '%'.$needle.'%'])) {
                return true;
            }
        }

        return false;
    }

    public function testTheAnswerDoesNotSayWhetherTheProfessorExists(): void
    {
        $pair = $this->pair(self::NAME);
        $pair->getProfessor()->setStatus(ProfessorStatus::Hidden);
        $this->em->flush();
        $body = ['subject' => 'professor', 'type' => 'acceso', 'about' => 'UDP', 'requesterName' => 'Ana', 'requesterEmail' => 'ana@example.com', 'message' => 'Mi mensaje'];

        $known = $this->api(201, 'POST', '/api/data_requests', $body + ['professor' => '/api/professors/'.$pair->getProfessor()->getId()]);
        $unknown = $this->api(201, 'POST', '/api/data_requests', $body + ['professor' => '/api/professors/00000000-0000-7000-8000-000000000000']);
        $trapped = $this->api(201, 'POST', '/api/data_requests', $body + ['honeypot' => 'x']);

        self::assertCount(0, $this->mails());
        self::assertSame(array_keys($known), array_keys($unknown));
        self::assertSame(array_keys($known), array_keys($trapped));
        self::assertArrayNotHasKey('professor', $known);
        self::assertArrayNotHasKey('requesterMessage', $known);
    }

    public function testReplyRequestPromisesAConversationAndPublishesNothing(): void
    {
        $admin = $this->admin();
        $pair = $this->pair(self::NAME);
        $request = $this->request('replica', $pair, ['message' => 'Quiero contestar']);

        $mails = $this->mails();
        self::assertCount(1, $mails, 'Sin ADMIN_EMAIL, solo el acuse.');
        self::assertSame(self::EMAIL, $mails[0]['to']);
        self::assertStringContainsString('se pondrá en contacto contigo', $mails[0]['text']);
        self::assertStringContainsString('No publicaremos nada', $mails[0]['text']);
        self::assertStringNotContainsString('Quiero contestar', $mails[0]['text']);

        self::assertSame('Quiero contestar', $this->api(200, 'GET', $request, null, $admin)['requesterMessage']);
        $this->api(200, 'POST', $request.'/resolve', ['action' => 'move_to_in_review'], $admin);
        $this->api(409, 'POST', $request.'/resolve', ['action' => 'resolve'], $admin);
        // Sin confirmar el correo no se puede acreditar la identidad.
        $this->api(409, 'POST', $request.'/resolve', ['action' => 'verify_identity'], $admin);
        self::assertSame(1, preg_match('/confirmar-solicitud\?token=(\w+)/', $mails[0]['text'], $match));
        $this->api(400, 'POST', '/api/data_requests/confirm', ['token' => 'inventado']);
        $this->api(204, 'POST', '/api/data_requests/confirm', ['token' => $match[1] ?? '']);
        $this->api(204, 'POST', '/api/data_requests/confirm', ['token' => $match[1] ?? '']);
        $this->api(200, 'POST', $request.'/resolve', ['action' => 'verify_identity'], $admin);
        $this->api(200, 'POST', $request.'/resolve', ['action' => 'resolve'], $admin);

        $public = $this->api(200, 'GET', '/api/professors/'.$pair->getProfessor()->getId());
        self::assertStringNotContainsString('Quiero contestar', json_encode($public, \JSON_THROW_ON_ERROR));
        $this->api(422, 'POST', '/api/data_requests', ['subject' => 'professor', 'about' => 'UDP', 'type' => 'replica', 'requesterName' => 'Ana', 'requesterEmail' => 'ana@example.com', 'message' => str_repeat('a', 2001)]);
    }

    public function testOppositionHidesTheProfessorForGood(): void
    {
        $admin = $this->admin();
        $student = $this->login('student');
        $pair = $this->pair(self::NAME);
        $professor = '/api/professors/'.$pair->getProfessor()->getId();
        $this->api(201, 'POST', '/api/reports', ['professor' => $professor, 'reason' => 'wrong_data']);

        $this->resolve($this->request('oposicion', $pair), $admin);
        self::assertStringContainsString('ya no son públicas', $this->mails()[0]['text']);

        $review = ['professorSubject' => '/api/professor_subjects/'.$pair->getId(), 'scoreGlobal' => 1, 'scoreDifficulty' => 1, 'scoreWorkload' => 1, 'scoreExamDifficulty' => 1];
        $this->api(400, 'POST', '/api/reviews', $review, $student);
        $this->api(404, 'GET', '/api/professor_subjects/'.$pair->getId(), null, $student);
        self::assertSame([], $this->api(200, 'GET', '/api/professors/search?name=Ursula')['member']);
        self::assertNull($this->queued($admin, 'professor', basename($professor)));
        $this->api(409, 'POST', $professor.'/moderate', ['action' => 'restore'], $admin);
    }

    public function testHiddenRejectedErasedAndMissingAreTheSame404(): void
    {
        $admin = $this->admin();
        $erased = $this->pair(self::NAME);
        $this->resolve($this->request('supresion', $erased), $admin);
        $ids = ['00000000-0000-7000-8000-000000000000', (string) $erased->getProfessor()->getId()];
        foreach ([ProfessorStatus::Hidden, ProfessorStatus::Rejected, ProfessorStatus::Pending] as $status) {
            $professor = (new Professor())->setFullName('Otra Persona')->setStatus($status);
            $this->em->persist($professor);
            $ids[] = (string) $professor->getId();
        }
        $this->em->flush();

        foreach ([null, $this->login('student')] as $token) {
            $answers = [];
            foreach ($ids as $id) {
                $answer = $this->api(404, 'GET', '/api/professors/'.$id, null, $token);
                unset($answer['trace']);
                $answers[] = $answer;
            }
            self::assertCount(1, array_unique($answers, \SORT_REGULAR));
        }
    }

    public function testSuppressionLeavesNoTraceOfTheName(): void
    {
        $admin = $this->admin();
        $author = $this->login('author');
        $pair = $this->pair(self::NAME);
        $professor = '/api/professors/'.$pair->getProfessor()->getId();
        $other = $this->pair('Otra Docente', $pair->getSubject()->getDegree()->getUniversity());

        // El nombre repartido por donde puede acabar.
        $report = fn (array $body) => $this->api(201, 'POST', '/api/reports', $body + ['reason' => 'other', 'contactEmail' => 'vecino@example.com']);
        $report(['professor' => $professor, 'reasonOtherText' => 'Quiñones-Roca se ha jubilado']);
        $resolved = $report(['professor' => $professor, 'reasonOtherText' => self::NAME]);
        $this->api(200, 'POST', '/api/reports/'.$resolved['id'].'/resolve', ['action' => 'dismiss', 'resolutionNote' => 'Hablado con '.self::NAME], $admin);
        $kept = $report(['subject' => '/api/subjects/'.$other->getSubject()->getId(), 'reasonOtherText' => 'El curso está mal']);
        $report(['degree' => '/api/degrees/'.$other->getSubject()->getDegree()->getId(), 'reasonOtherText' => 'Aquí da clase URSULA QUINONES ROCA.']);
        $this->request('acceso', $pair, ['message' => 'Soy '.self::NAME]);
        $this->request('rectificacion', null, ['message' => 'Mi ficha está mal']);
        $this->api(201, 'POST', '/api/professors', ['fullName' => 'Ursula Quiñones Roca'], $author);

        $request = $this->request('supresion', $pair, ['message' => 'Quiero que se borre todo']);
        $this->confirm($request);
        foreach (['move_to_in_review', 'verify_identity'] as $action) {
            $this->api(200, 'POST', $request.'/resolve', ['action' => $action, 'resolutionNote' => 'DNI de '.self::NAME], $admin);
        }
        self::assertTrue($this->databaseContains('quiñones'));
        $this->api(200, 'POST', $request.'/resolve', ['action' => 'resolve', 'resolutionNote' => 'Cerrado con '.self::NAME], $admin);

        $mails = $this->mails();
        self::assertEqualsCanonicalizing([self::EMAIL, self::EMAIL, self::EMAIL, 'vecino@example.com'], array_column($mails, 'to'));
        foreach ($mails as $mail) {
            self::assertStringNotContainsStringIgnoringCase('quiñones', $mail['text']);
        }

        foreach (['quiñones', 'quinones', 'ursula'] as $needle) {
            self::assertFalse($this->databaseContains($needle), $needle);
        }
        self::assertSame('El curso está mal', $this->api(200, 'GET', '/api/reports/'.$kept['id'], null, $admin)['reasonOtherText']);
        $this->api(200, 'GET', '/api/professors/'.$other->getProfessor()->getId());

        $closed = $this->api(200, 'GET', $request, null, $admin);
        self::assertSame('resolved', $closed['status']);
        self::assertArrayHasKey('identityVerifiedAt', $closed);
        foreach (['approve', 'restore', 'dismiss'] as $action) {
            $this->api(409, 'POST', $professor.'/moderate', ['action' => $action], $admin);
        }
        self::assertNull($this->queued($admin, 'professor', basename($professor)));
    }

    public function testAnErasedProfessorCannotBeProposedAgain(): void
    {
        $admin = $this->admin();
        $pair = $this->pair(self::NAME);
        $university = $pair->getSubject()->getDegree()->getUniversity();
        $elsewhere = $this->pair('Docente Cualquiera', $this->university('Otra Universidad'));
        $this->resolve($this->request('supresion', $pair), $admin);
        $local = $this->login('local', ['ROLE_USER'], $university);
        $foreign = $this->login('foreign', ['ROLE_USER'], $elsewhere->getSubject()->getDegree()->getUniversity());

        foreach ([self::NAME, 'QUINONES  roca. Ursula', 'Ursula Quiñones Roca'] as $name) {
            $detail = $this->api(409, 'POST', '/api/professors', ['fullName' => $name], $local)['detail'];
            self::assertDoesNotMatchRegularExpression('/supr|rgpd|derecho|solicit|borra/i', $detail);
        }

        // En otra universidad puede ser otra persona; en la suya, no.
        $namesake = $this->api(201, 'POST', '/api/professors', ['fullName' => self::NAME], $foreign)['@id'];
        $this->api(201, 'POST', '/api/professor_subjects', ['professor' => $namesake, 'subject' => '/api/subjects/'.$elsewhere->getSubject()->getId()], $foreign);
        $subject = ['subject' => '/api/subjects/'.$pair->getSubject()->getId()];
        $blocked = $this->api(409, 'POST', '/api/professor_subjects', ['professor' => $namesake] + $subject, $foreign)['detail'];
        self::assertSame(ProfessorSubjectProcessor::CONFLICT, $blocked);

        // El mismo 409 que un vínculo repetido: no revela el motivo.
        $repeated = ['professor' => '/api/professors/'.$elsewhere->getProfessor()->getId(), 'subject' => '/api/subjects/'.$elsewhere->getSubject()->getId()];
        self::assertSame($blocked, $this->api(409, 'POST', '/api/professor_subjects', $repeated, $foreign)['detail']);
        $this->api(201, 'POST', '/api/professors', ['fullName' => 'Úrsula Quiñones'], $local);
    }

    public function testWithoutSubjectsTheBlockCoversEveryUniversity(): void
    {
        $admin = $this->admin();
        $professor = (new Professor())->setFullName(self::NAME);
        $this->em->persist($professor);
        $this->em->flush();
        $request = $this->api(201, 'POST', '/api/data_requests', ['subject' => 'professor', 'type' => 'supresion', 'requesterName' => self::NAME, 'requesterEmail' => self::EMAIL, 'professor' => '/api/professors/'.$professor->getId()])['@id'];

        $this->resolve($request, $admin);

        $this->api(409, 'POST', '/api/professors', ['fullName' => self::NAME], $this->login('any', ['ROLE_USER'], $this->university()));
    }

    public function testRejectingTellsTheRequesterHowToComplain(): void
    {
        $admin = $this->admin();
        $request = $this->request('oposicion', null);
        $this->api(200, 'POST', $request.'/resolve', ['action' => 'reject', 'resolutionNote' => 'Nota interna'], $admin);

        $mail = $this->mails()[0];
        self::assertSame(self::EMAIL, $mail['to']);
        self::assertStringContainsString('Agencia Española de Protección de Datos', $mail['text']);
        self::assertStringNotContainsString('Nota interna', $mail['text']);
        self::assertCount(1, self::getContainer()->get(DataRequestRepository::class)->findAll());
    }

    public function testAdminNoticeIsOptionalAndAcknowledgementsAreCapped(): void
    {
        foreach (['' => [], 'admin@example.com' => ['admin@example.com']] as $adminEmail => $expected) {
            $sent = [];
            $mailer = $this->createStub(MailerInterface::class);
            $mailer->method('send')->willReturnCallback(static function ($email) use (&$sent): void {
                $sent[] = $email->getTo()[0]->getAddress();
            });
            $limiter = new RateLimiterFactory(['id' => 'ack', 'policy' => 'fixed_window', 'limit' => 2, 'interval' => '1 day'], new InMemoryStorage());
            $notifier = new Notifier($mailer, new NullLogger(), $limiter, 'web@example.com', (string) $adminEmail, 'https://web.example');

            $notifier->queueForAdmin('Aviso', 'Texto');
            $notifier->send();
            self::assertSame($expected, $sent);

            foreach (['victima@example.com', 'Victima@example.com', 'victima@example.com'] as $to) {
                $notifier->queueAcknowledgement($to, 'Acuse', 'Texto');
            }
            $notifier->send();
            self::assertCount(\count($expected) + 2, $sent);
        }
    }

    public function testAMailFailureDoesNotLoseTheRequest(): void
    {
        $mailer = $this->createStub(MailerInterface::class);
        $mailer->method('send')->willThrowException(new \RuntimeException('550 <privado@example.com>'));
        $logger = new class extends AbstractLogger {
            /** @var list<string> */
            public array $lines = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->lines[] = $message.json_encode($context, \JSON_THROW_ON_ERROR);
            }
        };
        $limiter = new RateLimiterFactory(['id' => 'ack', 'policy' => 'no_limit'], new InMemoryStorage());
        $notifier = new Notifier($mailer, $logger, $limiter, 'web@example.com', '', 'https://web.example');

        $notifier->queue('privado@example.com', 'Asunto', 'Texto');
        $notifier->send();

        self::assertCount(1, $logger->lines);
        self::assertStringNotContainsString('privado@', $logger->lines[0]);
    }
}
