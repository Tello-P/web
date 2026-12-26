<?php

namespace App\Tests\Api;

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
        self::assertSame([40, 12, 3], array_column($summary['subjects'], 'reviewCount'));
        self::assertSame(52, $summary['overall']['reviewCount']);

        $check = new CommandTester($application->find('app:professors:recalculate-aggregates'));
        $check->execute([]);
        self::assertStringContainsString('cuadran', $check->getDisplay());
    }
}
