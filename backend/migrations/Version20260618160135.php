<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

// Sprint 4: I4.4 añade idx_professor_status (evita seq-scan en el WHERE
// professor.status = :status de ReviewRepository::findAllVisible/
// findVisibleById y de ProfessorVisibilityExtension). Extra (createdBy):
// degree/subject ganan created_by_id, nullable porque las filas existentes
// no tienen autor conocido (DegreeVoter/SubjectVoter tratan null como
// "solo ROLE_ADMIN puede editarla").
//
// NOTA OPERATIVA (igual que en Version20260618102130/Version20260618105748):
// se eliminó del diff autogenerado el `DROP INDEX idx_professor_name_trgm`
// espurio — Doctrine no conoce ese índice GIN con operator class porque no
// está en los atributos de la entidad, así que cualquier diff que toque
// `professor` lo propone para borrar. Revisar a mano en futuros diffs.
final class Version20260618160135 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'I4.4: idx_professor_status. Extra: created_by_id en degree/subject.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE degree ADD created_by_id UUID DEFAULT NULL');
        $this->addSql(<<<'SQL'
            ALTER TABLE
              degree
            ADD
              CONSTRAINT FK_A7A36D63B03A8386 FOREIGN KEY (created_by_id) REFERENCES app_user (id) ON DELETE NO ACTION NOT DEFERRABLE
        SQL);
        $this->addSql('CREATE INDEX IDX_A7A36D63B03A8386 ON degree (created_by_id)');
        $this->addSql('ALTER TABLE subject ADD created_by_id UUID DEFAULT NULL');
        $this->addSql(<<<'SQL'
            ALTER TABLE
              subject
            ADD
              CONSTRAINT FK_FBCE3E7AB03A8386 FOREIGN KEY (created_by_id) REFERENCES app_user (id) ON DELETE NO ACTION NOT DEFERRABLE
        SQL);
        $this->addSql('CREATE INDEX IDX_FBCE3E7AB03A8386 ON subject (created_by_id)');
        $this->addSql('CREATE INDEX idx_professor_status ON professor (status)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_professor_status');
        $this->addSql('ALTER TABLE degree DROP CONSTRAINT FK_A7A36D63B03A8386');
        $this->addSql('DROP INDEX IDX_A7A36D63B03A8386');
        $this->addSql('ALTER TABLE degree DROP created_by_id');
        $this->addSql('ALTER TABLE subject DROP CONSTRAINT FK_FBCE3E7AB03A8386');
        $this->addSql('DROP INDEX IDX_FBCE3E7AB03A8386');
        $this->addSql('ALTER TABLE subject DROP created_by_id');
    }
}
