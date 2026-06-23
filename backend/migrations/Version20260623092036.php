<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

// Sprint 5, I5.1: tabla report + 3 garantías a nivel BD que el validador de
// aplicación (ReportInput) replica para dar 422 con mensaje claro, pero que
// deben existir aquí como barrera dura (ver comentario en Report.php):
//
// 1) CHECK exactamente una FK (review_id XOR professor_id).
// 2) Índices únicos parciales (reporter_id, review_id)/(reporter_id,
//    professor_id) WHERE status='pending' AND <fk> IS NOT NULL — el
//    IS NOT NULL evita que Postgres trate cada NULL como distinto y deje el
//    índice sin aportar unicidad real entre filas del otro tipo de FK.
//
// NOTA OPERATIVA (igual que en migraciones anteriores que tocan `professor`):
// se eliminó del diff autogenerado el `DROP INDEX idx_professor_status` y
// `idx_professor_name_trgm` espurios.
final class Version20260623092036 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'I5.1: tabla report + CHECK exactamente-una-FK + índices únicos parciales anti-duplicado.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE report (id UUID NOT NULL, reason VARCHAR(30) NOT NULL, reason_other_text TEXT DEFAULT NULL, status VARCHAR(20) NOT NULL, resolution_note TEXT DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, resolved_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, review_id UUID DEFAULT NULL, professor_id UUID DEFAULT NULL, reporter_id UUID NOT NULL, resolved_by_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_C42F77843E2E969B ON report (review_id)');
        $this->addSql('CREATE INDEX IDX_C42F77847D2D84D5 ON report (professor_id)');
        $this->addSql('CREATE INDEX IDX_C42F7784E1CFE6F5 ON report (reporter_id)');
        $this->addSql('CREATE INDEX IDX_C42F77846713A32B ON report (resolved_by_id)');
        $this->addSql('ALTER TABLE report ADD CONSTRAINT FK_C42F77843E2E969B FOREIGN KEY (review_id) REFERENCES review (id) ON DELETE NO ACTION NOT DEFERRABLE');
        $this->addSql('ALTER TABLE report ADD CONSTRAINT FK_C42F77847D2D84D5 FOREIGN KEY (professor_id) REFERENCES professor (id) ON DELETE NO ACTION NOT DEFERRABLE');
        $this->addSql('ALTER TABLE report ADD CONSTRAINT FK_C42F7784E1CFE6F5 FOREIGN KEY (reporter_id) REFERENCES app_user (id) ON DELETE NO ACTION NOT DEFERRABLE');
        $this->addSql('ALTER TABLE report ADD CONSTRAINT FK_C42F77846713A32B FOREIGN KEY (resolved_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE report ADD CONSTRAINT chk_report_exactly_one_target CHECK ((review_id IS NOT NULL)::int + (professor_id IS NOT NULL)::int = 1)');
        $this->addSql('CREATE UNIQUE INDEX uniq_report_pending_review ON report (reporter_id, review_id) WHERE (status = \'pending\' AND review_id IS NOT NULL)');
        $this->addSql('CREATE UNIQUE INDEX uniq_report_pending_professor ON report (reporter_id, professor_id) WHERE (status = \'pending\' AND professor_id IS NOT NULL)');
        $this->addSql('ALTER TABLE review ALTER excluded_from_aggregate DROP DEFAULT');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE report DROP CONSTRAINT FK_C42F77843E2E969B');
        $this->addSql('ALTER TABLE report DROP CONSTRAINT FK_C42F77847D2D84D5');
        $this->addSql('ALTER TABLE report DROP CONSTRAINT FK_C42F7784E1CFE6F5');
        $this->addSql('ALTER TABLE report DROP CONSTRAINT FK_C42F77846713A32B');
        $this->addSql('DROP TABLE report');
        $this->addSql('ALTER TABLE review ALTER excluded_from_aggregate SET DEFAULT false');
    }
}
