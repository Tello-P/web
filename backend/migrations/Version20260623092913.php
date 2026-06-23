<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

// Sprint 5, I5.2: tabla data_request (circuito de derechos RGPD).
//
// NOTA OPERATIVA (igual que en migraciones anteriores): se eliminó del diff
// autogenerado el `DROP INDEX idx_professor_status`/`idx_professor_name_trgm`
// (Sprint 2/4) y también `uniq_report_pending_professor`/
// `uniq_report_pending_review` (Sprint 5, I5.1) — ninguno de los tres está
// declarado vía atributos Doctrine, así que cualquier diff que toque su
// tabla los propone para borrar.
final class Version20260623092913 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'I5.2: tabla data_request.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE data_request (id UUID NOT NULL, type VARCHAR(20) NOT NULL, requester_name VARCHAR(200) NOT NULL, requester_email VARCHAR(180) NOT NULL, status VARCHAR(20) NOT NULL, sla_deadline TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, resolution_note TEXT DEFAULT NULL, identity_verified_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, resolved_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, professor_id UUID DEFAULT NULL, resolved_by_id UUID DEFAULT NULL, identity_verified_by_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_5F9CD96E7D2D84D5 ON data_request (professor_id)');
        $this->addSql('CREATE INDEX IDX_5F9CD96E6713A32B ON data_request (resolved_by_id)');
        $this->addSql('CREATE INDEX IDX_5F9CD96ED1522F63 ON data_request (identity_verified_by_id)');
        $this->addSql('ALTER TABLE data_request ADD CONSTRAINT FK_5F9CD96E7D2D84D5 FOREIGN KEY (professor_id) REFERENCES professor (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE data_request ADD CONSTRAINT FK_5F9CD96E6713A32B FOREIGN KEY (resolved_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE data_request ADD CONSTRAINT FK_5F9CD96ED1522F63 FOREIGN KEY (identity_verified_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE data_request DROP CONSTRAINT FK_5F9CD96E7D2D84D5');
        $this->addSql('ALTER TABLE data_request DROP CONSTRAINT FK_5F9CD96E6713A32B');
        $this->addSql('ALTER TABLE data_request DROP CONSTRAINT FK_5F9CD96ED1522F63');
        $this->addSql('DROP TABLE data_request');
    }
}
