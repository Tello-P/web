<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Lo que proponen los usuarios no es público hasta que un admin lo aprueba:
 * grados, asignaturas y vínculos tienen estado, y docentes y vínculos recuerdan
 * quién los propuso. Lo que ya existía sigue publicado.
 */
final class Version20261223210000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Estado de moderación en grados, asignaturas y vínculos, y autor en docentes y vínculos.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE degree ADD status VARCHAR(20) DEFAULT 'published' NOT NULL");
        $this->addSql("ALTER TABLE subject ADD status VARCHAR(20) DEFAULT 'published' NOT NULL");
        $this->addSql("ALTER TABLE professor_subject ADD status VARCHAR(20) DEFAULT 'published' NOT NULL");
        $this->addSql('ALTER TABLE professor_subject ADD created_by_id UUID DEFAULT NULL');
        $this->addSql('ALTER TABLE professor_subject ADD CONSTRAINT FK_A4E1512EB03A8386 FOREIGN KEY (created_by_id) REFERENCES app_user (id) ON DELETE NO ACTION NOT DEFERRABLE');
        $this->addSql('CREATE INDEX IDX_A4E1512EB03A8386 ON professor_subject (created_by_id)');
        $this->addSql('ALTER TABLE professor ADD created_by_id UUID DEFAULT NULL');
        $this->addSql('ALTER TABLE professor ADD CONSTRAINT FK_790DD7E3B03A8386 FOREIGN KEY (created_by_id) REFERENCES app_user (id) ON DELETE NO ACTION NOT DEFERRABLE');
        $this->addSql('CREATE INDEX IDX_790DD7E3B03A8386 ON professor (created_by_id)');
    }

    public function down(Schema $schema): void
    {
        // Sin columna de estado, lo no aprobado pasaría a ser público.
        $this->abortIf(
            0 < (int) $this->connection->fetchOne("SELECT (SELECT COUNT(*) FROM degree WHERE status <> 'published') + (SELECT COUNT(*) FROM subject WHERE status <> 'published') + (SELECT COUNT(*) FROM professor_subject WHERE status <> 'published')"),
            'Hay elementos del catálogo sin publicar: revísalos o bórralos antes de deshacer esta migración.',
        );

        $this->addSql('ALTER TABLE professor DROP CONSTRAINT FK_790DD7E3B03A8386');
        $this->addSql('DROP INDEX IDX_790DD7E3B03A8386');
        $this->addSql('ALTER TABLE professor DROP created_by_id');
        $this->addSql('ALTER TABLE professor_subject DROP CONSTRAINT FK_A4E1512EB03A8386');
        $this->addSql('DROP INDEX IDX_A4E1512EB03A8386');
        $this->addSql('ALTER TABLE professor_subject DROP created_by_id');
        $this->addSql('ALTER TABLE professor_subject DROP status');
        $this->addSql('ALTER TABLE subject DROP status');
        $this->addSql('ALTER TABLE degree DROP status');
    }
}
