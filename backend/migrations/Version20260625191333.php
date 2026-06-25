<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260625191333 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP INDEX idx_professor_status');
        $this->addSql('DROP INDEX idx_professor_name_trgm');
        $this->addSql('DROP INDEX uniq_report_pending_professor');
        $this->addSql('DROP INDEX uniq_report_pending_review');
        $this->addSql('ALTER TABLE review ALTER score_difficulty TYPE INT');
        $this->addSql('ALTER TABLE review ALTER score_workload TYPE INT');
        $this->addSql('ALTER TABLE review ALTER score_exam_difficulty TYPE INT');
        $this->addSql('ALTER TABLE review RENAME COLUMN assignments_boost_grade_a_lot TO assignments_boost_grade_alot');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE INDEX idx_professor_status ON professor (status)');
        $this->addSql('CREATE INDEX idx_professor_name_trgm ON professor (full_name)');
        $this->addSql('CREATE UNIQUE INDEX uniq_report_pending_professor ON report (reporter_id, professor_id) WHERE (((status)::text = \'pending\'::text) AND (professor_id IS NOT NULL))');
        $this->addSql('CREATE UNIQUE INDEX uniq_report_pending_review ON report (reporter_id, review_id) WHERE (((status)::text = \'pending\'::text) AND (review_id IS NOT NULL))');
        $this->addSql('ALTER TABLE review ALTER score_difficulty TYPE SMALLINT');
        $this->addSql('ALTER TABLE review ALTER score_workload TYPE SMALLINT');
        $this->addSql('ALTER TABLE review ALTER score_exam_difficulty TYPE SMALLINT');
        $this->addSql('ALTER TABLE review RENAME COLUMN assignments_boost_grade_alot TO assignments_boost_grade_a_lot');
    }
}
