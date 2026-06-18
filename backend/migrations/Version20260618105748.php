<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
// I3.1: completa Review con la relación a ProfessorSubject, academic_year,
// status, updated_at (mide el cooldown de 30 días) y deleted_at (soft
// delete). Se eliminó del diff autogenerado el DROP/CREATE INDEX espurio
// sobre idx_professor_name_trgm: Doctrine no conoce ese índice GIN (no está
// en los atributos de Professor), así que cualquier diff que toque columnas
// de una tabla relacionada "cree" que hay que recrearlo sin gin_trgm_ops.
// Mismo caso ya documentado en Version20260618102130.
final class Version20260618105748 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE review ADD academic_year INT NOT NULL');
        $this->addSql('ALTER TABLE review ADD status VARCHAR(20) NOT NULL');
        $this->addSql('ALTER TABLE review ADD updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL');
        $this->addSql('ALTER TABLE review ADD deleted_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE review ADD professor_subject_id UUID NOT NULL');
        $this->addSql(<<<'SQL'
            ALTER TABLE
              review
            ADD
              CONSTRAINT FK_794381C6203F1085 FOREIGN KEY (professor_subject_id) REFERENCES professor_subject (id) ON DELETE NO ACTION NOT DEFERRABLE
        SQL);
        $this->addSql('CREATE INDEX IDX_794381C6203F1085 ON review (professor_subject_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_user_professor_subject ON review (user_id, professor_subject_id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE review DROP CONSTRAINT FK_794381C6203F1085');
        $this->addSql('DROP INDEX IDX_794381C6203F1085');
        $this->addSql('DROP INDEX uniq_user_professor_subject');
        $this->addSql('ALTER TABLE review DROP academic_year');
        $this->addSql('ALTER TABLE review DROP status');
        $this->addSql('ALTER TABLE review DROP updated_at');
        $this->addSql('ALTER TABLE review DROP deleted_at');
        $this->addSql('ALTER TABLE review DROP professor_subject_id');
    }
}
