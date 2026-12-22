<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Huellas de los docentes suprimidos, para que nadie los vuelva a proponer. Es un
 * HMAC: de la tabla no se puede sacar el nombre.
 */
final class Version20261223230000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Tabla suppressed_name con el HMAC de los docentes suprimidos.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE suppressed_name (id UUID NOT NULL, fingerprint VARCHAR(64) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_C53E0901FC0B754A ON suppressed_name (fingerprint)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE suppressed_name');
    }
}
