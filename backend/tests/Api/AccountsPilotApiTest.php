<?php

namespace App\Tests\Api;

use App\Entity\Report;
use App\Entity\Review;
use App\Enum\ReportReason;
use App\EventListener\LoginRateLimitListener;
use App\Service\AcademicYear;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

/**
 * Cuentas sin alias, dominios por universidad, vista de administración de
 * usuarios, límites de login y métricas del piloto.
 */
final class AccountsPilotApiTest extends PilotTestCase
{
    public function testMeHasUniversityAndRolesAndNothingElse(): void
    {
        $university = $this->university();
        $token = $this->login('me', ['ROLE_USER'], $university);

        self::assertSame([
            'id' => (string) $this->user('me')->getId(),
            'university' => ['id' => (string) $university->getId(), 'name' => 'Universidad de Pruebas', 'acronym' => 'UDP'],
            'roles' => ['ROLE_USER'],
        ], $this->api(200, 'GET', '/api/me', null, $token));
        $this->api(401, 'GET', '/api/me');
    }

    public function testOnlyAdminsManageUniversityDomains(): void
    {
        $university = '/api/universities/'.$this->university()->getId();
        $body = ['domain' => ' Alumnos.Dominio.example ', 'kind' => 'alumni', 'university' => $university];
        $admin = $this->admin();
        $student = $this->login('student');

        $this->api(401, 'GET', '/api/university_domains');
        $this->api(403, 'GET', '/api/university_domains', null, $student);
        $this->api(403, 'POST', '/api/university_domains', $body, $student);

        $domain = $this->api(201, 'POST', '/api/university_domains', $body, $admin);
        self::assertSame('alumnos.dominio.example', $domain['domain']);
        $this->api(403, 'GET', $domain['@id'], null, $student);
        $this->api(403, 'DELETE', $domain['@id'], null, $student);
        self::assertStringNotContainsString('dominio.example', json_encode($this->api(200, 'GET', $university), \JSON_THROW_ON_ERROR));

        $this->api(409, 'POST', '/api/university_domains', $body, $admin);
        $this->api(422, 'POST', '/api/university_domains', ['domain' => 'ana@dominio.example'] + $body, $admin);
        $this->api(422, 'POST', '/api/university_domains', ['domain' => 'otro.example', 'kind' => 'student'], $admin);
        $this->api(201, 'POST', '/api/university_domains', ['domain' => 'docentes.dominio.example', 'kind' => 'staff'] + $body, $admin);
        self::assertCount(2, $this->api(200, 'GET', '/api/university_domains?university='.basename($university), null, $admin)['member']);

        self::assertSame('student', $this->api(200, 'PUT', $domain['@id'], ['kind' => 'student'] + $body, $admin)['kind']);
        // Borrar la universidad se lleva sus dominios, como cuando eran una columna.
        $this->api(204, 'DELETE', $university, null, $admin);
        $left = array_column($this->api(200, 'GET', '/api/university_domains', null, $admin)['member'], 'domain');
        self::assertNotContains('alumnos.dominio.example', $left);
        self::assertNotContains('docentes.dominio.example', $left);
    }

    public function testAdminsSeeWhatTheyNeedToSuspendAnAccountButNeverTheEmail(): void
    {
        $admin = $this->admin();
        $pair = $this->pair();
        $student = $this->login('noisy', ['ROLE_USER'], $pair->getSubject()->getDegree()->getUniversity());
        $user = $this->user('noisy');
        $review = (new Review())->setUser($user)->setProfessorSubject($pair)->setScoreGlobal(1)->setScoreDifficulty(1)->setScoreWorkload(1)->setAcademicYear(AcademicYear::current());
        $pair->addReviewScore(1);
        $this->em->persist($review);
        $this->em->flush();
        $iri = '/api/users/'.$user->getId();

        $listed = array_column($this->api(200, 'GET', '/api/users', null, $admin)['member'], null, 'id');
        $row = $listed[(string) $user->getId()];
        self::assertTrue($row['isVerified']);
        self::assertFalse($row['isBanned']);
        self::assertSame(1, $row['reviewCount']);
        self::assertSame('UDP', $row['university']['acronym']);
        self::assertSame(0, $listed[(string) $this->user('admin')->getId()]['reviewCount']);
        self::assertStringNotContainsString('@uni.example', json_encode($listed, \JSON_THROW_ON_ERROR));

        $this->api(200, 'POST', $iri.'/ban', ['action' => 'ban'], $admin);
        self::assertTrue($this->api(200, 'GET', $iri, null, $admin)['isBanned']);
        self::assertSame([(string) $user->getId()], array_column($this->api(200, 'GET', '/api/users?isBanned=true', null, $admin)['member'], 'id'));
        $this->api(401, 'GET', '/api/me', null, $student);

        $other = $this->login('other');
        $this->api(403, 'GET', '/api/users', null, $other);
        $this->api(403, 'GET', $iri, null, $other);
        $this->api(200, 'GET', '/api/users/'.$this->user('other')->getId(), null, $other);
        $this->api(405, 'PATCH', '/api/users/'.$this->user('other')->getId(), ['username' => 'alias'], $other);
    }

    public function testAccountsCreatedTogetherCanAllBeDeletedAndForgetTheirContact(): void
    {
        $pair = $this->pair();
        foreach (['first', 'second'] as $name) {
            $token = $this->login($name, ['ROLE_USER'], $pair->getSubject()->getDegree()->getUniversity());
            $user = $this->user($name);
            $report = (new Report())->setReporter($user)->setProfessor($this->fresh($pair->getProfessor()))->setReason(ReportReason::WrongData)->setContactEmail($name.'@uni.example');
            $this->em->persist($report);
            $this->em->flush();

            $this->api(204, 'DELETE', '/api/users/'.$user->getId(), null, $token);
            self::assertNull($this->fresh($report)->getContactEmail());
            self::assertNull($this->fresh($user)->getUniversity());
        }
    }

    public function testLoginIgnoresTheCaseOfTheEmail(): void
    {
        $this->login('mayusculas');
        self::assertArrayHasKey('token', $this->api(200, 'POST', '/login', ['email' => 'Mayusculas@UNI.example', 'password' => 'a-strong-password']));
    }

    public function testLoginLimitsAreLooseByIpAndStrictByIpAndAccount(): void
    {
        $factory = static fn (string $id, int $limit): RateLimiterFactory => new RateLimiterFactory(['id' => $id, 'policy' => 'fixed_window', 'limit' => $limit, 'interval' => '1 minute'], new InMemoryStorage());
        $listener = new LoginRateLimitListener($factory('ip', 30), $factory('account', 5));
        $attempt = function (string $email, string $ip) use ($listener): bool {
            $request = Request::create('/login', 'POST', server: ['REMOTE_ADDR' => $ip], content: json_encode(['email' => $email], \JSON_THROW_ON_ERROR));
            try {
                $listener->onKernelRequest(new RequestEvent($this->createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST));
            } catch (TooManyRequestsHttpException) {
                return false;
            }

            return true;
        };

        foreach (['ana@uni.example', 'Ana@uni.example', ' ana@uni.example', 'ANA@UNI.EXAMPLE', 'ana@uni.example'] as $email) {
            self::assertTrue($attempt($email, '10.0.0.1'));
        }
        self::assertFalse($attempt('aNa@uni.example', '10.0.0.1'));
        self::assertTrue($attempt('luis@uni.example', '10.0.0.1'), 'Otra persona del mismo campus.');
        self::assertTrue($attempt('ana@uni.example', '10.0.0.2'), 'Nadie bloquea a otro desde fuera.');

        for ($i = 0; $i < 23; ++$i) {
            self::assertTrue($attempt("persona-$i@uni.example", '10.0.0.1'), (string) $i);
        }
        self::assertFalse($attempt('la-31@uni.example', '10.0.0.1'));
    }

    public function testPilotMetricsCountPeopleWithoutNamingThem(): void
    {
        $this->admin();
        $pair = $this->pair();
        $this->pair('Docente Sin Reseñas');
        for ($i = 0; $i < 5; ++$i) {
            $this->login('metric-'.$i);
            $this->em->persist((new Review())->setUser($this->user('metric-'.$i))->setProfessorSubject($pair)->setScoreGlobal(5)->setScoreDifficulty(5)->setScoreWorkload(5)->setAcademicYear(AcademicYear::current()));
        }
        $this->login('metric-idle');
        $this->em->flush();
        self::assertNotNull(self::$kernel);

        $tester = new CommandTester((new Application(self::$kernel))->find('app:pilot:metrics'));
        self::assertSame(0, $tester->execute([]));

        $output = $tester->getDisplay();
        self::assertMatchesRegularExpression('/5 o más reseñas\s+1 de 2\s+50 %/u', $output);
        self::assertMatchesRegularExpression('/Altas verificadas\s+6\s/u', $output);
        self::assertMatchesRegularExpression('/primera reseña\s+5 de 6\s+83 %/u', $output);
        self::assertStringNotContainsString('@', $output);
    }

    public function testQueueSizeCommandCountsWhatTheAdminSees(): void
    {
        $student = $this->login('student');
        $this->api(201, 'POST', '/api/professors', ['fullName' => 'Docente Nuevo'], $student);
        self::assertNotNull(self::$kernel);
        $tester = new CommandTester((new Application(self::$kernel))->find('app:moderation:check-queue-size'));

        self::assertSame(0, $tester->execute(['--threshold' => '1']));
        self::assertStringContainsString('1 professor', $tester->getDisplay());
        self::assertSame(1, $tester->execute(['--threshold' => '0']));
    }

    public function testAdministrationAccountsCannotBeSuspended(): void
    {
        $admin = $this->admin();
        $this->login('jefa', ['ROLE_ADMIN']);

        foreach (['admin', 'jefa'] as $name) {
            $this->api(409, 'POST', '/api/users/'.$this->user($name)->getId().'/ban', ['action' => 'ban'], $admin);
        }
    }

    public function testDatabaseConflictsAreExplainedWithoutSql(): void
    {
        $admin = $this->admin();
        $university = $this->pair()->getSubject()->getDegree()->getUniversity();

        $detail = $this->api(409, 'DELETE', '/api/universities/'.$university->getId(), null, $admin)['detail'];
        self::assertSame('No se puede borrar: hay contenido que depende de esto.', $detail);

        $error = $this->api(422, 'POST', '/api/universities', ['name' => $university->getName(), 'acronym' => 'X'], $admin);
        self::assertStringContainsString('Ya hay una universidad con ese nombre.', $error['detail']);
        self::assertStringContainsString('Este valor no debería estar vacío', $this->api(422, 'POST', '/api/universities', ['name' => '', 'acronym' => 'X'], $admin)['detail']);
    }

    public function testAdminReadsTheReplyOfAHiddenProfessor(): void
    {
        $admin = $this->admin();
        $pair = $this->pair();
        $url = '/api/admin/professor_subjects/'.$pair->getId().'/reply';
        self::assertArrayNotHasKey('text', $this->api(200, 'GET', $url, null, $admin));
        $this->api(200, 'PUT', $url, ['text' => 'Gracias por leerme.'], $admin);
        $this->api(200, 'POST', '/api/professors/'.$pair->getProfessor()->getId().'/moderate', ['action' => 'hide'], $admin);

        self::assertSame('Gracias por leerme.', $this->api(200, 'GET', $url, null, $admin)['text']);
        $this->api(403, 'GET', $url, null, $this->login('curiosa'));
        $this->api(401, 'GET', $url);
    }
}
