<?php

namespace App\Tests\Api;

use App\Entity\Degree;
use App\Entity\Professor;
use App\Entity\ProfessorSubject;
use App\Entity\Subject;
use App\Entity\User;
use App\Repository\ProfessorRepository;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class LoadDemoCommandTest extends PilotTestCase
{
    public function testLoadsEveryStateOnceAndKeepsAggregatesRight(): void
    {
        self::assertNotNull(self::$kernel);
        $application = new Application(self::$kernel);
        $demo = new CommandTester($application->find('app:demo:load'));
        self::assertSame(Command::FAILURE, $demo->execute([]), 'Sin fixtures no hay dónde colgarlos.');

        $university = $this->university();
        $this->login('x', ['ROLE_USER'], $university);
        foreach (['admin@udp.test', 'estudiante@udp.test'] as $email) {
            $this->em->persist((new User())->setEmail($email)->setPassword('x')->setVerified(true)->setUniversity($university));
        }
        $this->em->flush();

        $demo->execute([]);
        $demo->assertCommandIsSuccessful();
        $demo->execute([]);
        $demo->assertCommandIsSuccessful();
        self::assertStringContainsString('ya están cargados', $demo->getDisplay());

        $professors = self::getContainer()->get(ProfessorRepository::class)->findBy(['fullName' => 'Lucía Ferrer Montes']);
        self::assertCount(1, $professors);
        $this->em->clear();
        $summary = $this->api(200, 'GET', '/api/professors/'.$professors[0]->getId().'/summary');
        self::assertEqualsCanonicalizing([40, 12, 10, 3], array_column($summary['subjects'], 'reviewCount'));
        self::assertSame(65, $summary['overall']['reviewCount']);

        // Una docente con asignaturas de varios grados y una asignatura con varios docentes.
        $links = $this->em->getRepository(ProfessorSubject::class);
        self::assertCount(4, $links->findBy(['professor' => $this->em->getRepository(Professor::class)->findOneBy(['fullName' => 'Paula Quiroga Ortiz'])]));
        self::assertCount(3, $links->findBy(['subject' => $this->em->getRepository(Subject::class)->findOneBy(['name' => 'Cálculo I'])]));
        self::assertCount(1, $this->em->getRepository(Degree::class)->findBy(['name' => 'Grado en Matemáticas']));

        $check = new CommandTester($application->find('app:professors:recalculate-aggregates'));
        $check->execute([]);
        self::assertStringContainsString('cuadran', $check->getDisplay());
    }
}
