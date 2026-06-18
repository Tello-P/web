<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
// I2.3: pivote professor_subject. Constraint único [professor_id,
// subject_id] generado automáticamente por Doctrine a partir del atributo
// #[ORM\UniqueConstraint] de la entidad (no requirió SQL a mano).
//
// Se eliminaron del diff autogenerado dos líneas espurias sobre
// idx_professor_name_trgm (un DROP INDEX en up() y un CREATE INDEX sin
// gin_trgm_ops en down()): Doctrine no conoce ese índice GIN porque no está
// en los atributos de la entidad Professor, así que cualquier diff que
// toque esa tabla "cree" que el índice no debería existir. Comportamiento
// esperado y documentado en Version20260618101940 — no es un bug de esta
// migración.
final class Version20260618102130 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE professor_subject (id UUID NOT NULL, professor_id UUID NOT NULL, subject_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_A4E1512E7D2D84D5 ON professor_subject (professor_id)');
        $this->addSql('CREATE INDEX IDX_A4E1512E23EDC87 ON professor_subject (subject_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_professor_subject ON professor_subject (professor_id, subject_id)');
        $this->addSql('ALTER TABLE professor_subject ADD CONSTRAINT FK_A4E1512E7D2D84D5 FOREIGN KEY (professor_id) REFERENCES professor (id) ON DELETE NO ACTION NOT DEFERRABLE');
        $this->addSql('ALTER TABLE professor_subject ADD CONSTRAINT FK_A4E1512E23EDC87 FOREIGN KEY (subject_id) REFERENCES subject (id) ON DELETE NO ACTION NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE professor_subject DROP CONSTRAINT FK_A4E1512E7D2D84D5');
        $this->addSql('ALTER TABLE professor_subject DROP CONSTRAINT FK_A4E1512E23EDC87');
        $this->addSql('DROP TABLE professor_subject');
    }
}
