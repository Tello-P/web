<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

// Sprint 5, I5.1: auditoría de baneo en app_user (banned_by_id/banned_at) +
// excluded_from_aggregate en review (ver su comentario en la entidad).
//
// NOTA OPERATIVA (igual que en migraciones anteriores que tocan `professor`):
// se eliminó del diff autogenerado el `DROP INDEX idx_professor_status` y
// `idx_professor_name_trgm` espurios. DEFAULT false explícito en
// excluded_from_aggregate (el diff lo omitió) para no romper filas
// existentes al añadir una columna NOT NULL.
final class Version20260623091600 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'I5.1: app_user.banned_by_id/banned_at + review.excluded_from_aggregate.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user ADD banned_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE app_user ADD banned_by_id UUID DEFAULT NULL');
        $this->addSql('ALTER TABLE app_user ADD CONSTRAINT FK_88BDF3E9386B8E7 FOREIGN KEY (banned_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('CREATE INDEX IDX_88BDF3E9386B8E7 ON app_user (banned_by_id)');
        $this->addSql('ALTER TABLE review ADD excluded_from_aggregate BOOLEAN NOT NULL DEFAULT false');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user DROP CONSTRAINT FK_88BDF3E9386B8E7');
        $this->addSql('DROP INDEX IDX_88BDF3E9386B8E7');
        $this->addSql('ALTER TABLE app_user DROP banned_at');
        $this->addSql('ALTER TABLE app_user DROP banned_by_id');
        $this->addSql('ALTER TABLE review DROP excluded_from_aggregate');
    }
}
