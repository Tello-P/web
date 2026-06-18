<?php

namespace App\Tests\Entity;

use App\Entity\Professor;
use App\Enum\ProfessorStatus;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * I2.2: el enum ProfessorStatus debe persistirse como su backing value
 * (string), no como un ordinal ni el nombre de la clase.
 */
final class ProfessorEnumPersistenceTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{ProfessorStatus}>
     */
    public static function statusProvider(): iterable
    {
        foreach (ProfessorStatus::cases() as $case) {
            yield $case->value => [$case];
        }
    }

    /**
     * Lo que realmente prueba algo: el valor crudo almacenado en la columna
     * es el backing string esperado, vía una consulta SQL directa (no a
     * través del EntityManager, que ya sabría reconstruir el enum aunque la
     * columna guardase otra cosa).
     */
    public function testStatusIsStoredAsItsBackingStringValue(): void
    {
        self::bootKernel();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        /** @var Connection $connection */
        $connection = self::getContainer()->get(Connection::class);

        foreach (ProfessorStatus::cases() as $case) {
            $professor = new Professor();
            $professor->setFullName('Profesor '.$case->value)->setStatus($case);
            $em->persist($professor);
            $em->flush();

            $rawValue = $connection->fetchOne(
                'SELECT status FROM professor WHERE id = ?',
                [$professor->getId()->toRfc4122()]
            );

            self::assertSame($case->value, $rawValue);
        }
    }

    /**
     * Aserción complementaria, más débil de lo que parece: como los enums de
     * PHP son singletons, esto solo confirma que Doctrine mapea
     * string->enum correctamente al recargar, no una "identidad" en sentido
     * fuerte (ProfessorStatus::Pending === ProfessorStatus::Pending sería
     * true viniera de donde viniera).
     */
    public function testStatusReloadsAsTheSameEnumCaseAfterClear(): void
    {
        self::bootKernel();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);

        $professor = new Professor();
        $professor->setFullName('Profesor Reload')->setStatus(ProfessorStatus::Hidden);
        $em->persist($professor);
        $em->flush();
        $id = $professor->getId();

        $em->clear();

        $reloaded = $em->getRepository(Professor::class)->find($id);
        self::assertNotNull($reloaded);
        self::assertSame(ProfessorStatus::Hidden, $reloaded->getStatus());
    }
}
