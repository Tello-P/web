<?php

namespace App\Tests\Entity;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * I2.2: verifica de forma automatizada el criterio de aceptación que el
 * build plan describe como "verificable con \d professor" — el índice GIN
 * trigram debe existir, no solo la migración haberse "ejecutado sin error".
 */
final class ProfessorTrigramIndexTest extends KernelTestCase
{
    public function testGinTrigramIndexExistsOnProfessorFullName(): void
    {
        self::bootKernel();
        /** @var Connection $connection */
        $connection = self::getContainer()->get(Connection::class);

        $indexName = $connection->fetchOne(
            "SELECT indexname FROM pg_indexes WHERE tablename = 'professor' AND indexname = 'idx_professor_name_trgm'"
        );

        self::assertSame('idx_professor_name_trgm', $indexName);
    }
}
