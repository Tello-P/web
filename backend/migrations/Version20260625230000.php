<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260625230000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Migra valores de reason obsoletos (lenguaje_inapropiado, informacion_falsa) a otro';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("UPDATE report SET reason = 'otro' WHERE reason NOT IN ('spam', 'nombre_inapropiado', 'nombre_incorrecto', 'otro')");
    }

    public function down(Schema $schema): void
    {
        // No reversible: los valores originales se pierden
    }
}
