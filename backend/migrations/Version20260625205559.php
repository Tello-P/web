<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260625205559 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE report ADD subject_id UUID DEFAULT NULL');
        $this->addSql('ALTER TABLE report ADD degree_id UUID DEFAULT NULL');
        $this->addSql('ALTER TABLE report ADD target_user_id UUID DEFAULT NULL');
        $this->addSql('ALTER TABLE report ADD CONSTRAINT FK_C42F778423EDC87 FOREIGN KEY (subject_id) REFERENCES subject (id) ON DELETE NO ACTION NOT DEFERRABLE');
        $this->addSql('ALTER TABLE report ADD CONSTRAINT FK_C42F7784B35C5756 FOREIGN KEY (degree_id) REFERENCES degree (id) ON DELETE NO ACTION NOT DEFERRABLE');
        $this->addSql('ALTER TABLE report ADD CONSTRAINT FK_C42F77846C066AFE FOREIGN KEY (target_user_id) REFERENCES app_user (id) ON DELETE NO ACTION NOT DEFERRABLE');
        $this->addSql('CREATE INDEX IDX_C42F778423EDC87 ON report (subject_id)');
        $this->addSql('CREATE INDEX IDX_C42F7784B35C5756 ON report (degree_id)');
        $this->addSql('CREATE INDEX IDX_C42F77846C066AFE ON report (target_user_id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE report DROP CONSTRAINT FK_C42F778423EDC87');
        $this->addSql('ALTER TABLE report DROP CONSTRAINT FK_C42F7784B35C5756');
        $this->addSql('ALTER TABLE report DROP CONSTRAINT FK_C42F77846C066AFE');
        $this->addSql('DROP INDEX IDX_C42F778423EDC87');
        $this->addSql('DROP INDEX IDX_C42F7784B35C5756');
        $this->addSql('DROP INDEX IDX_C42F77846C066AFE');
        $this->addSql('ALTER TABLE report DROP subject_id');
        $this->addSql('ALTER TABLE report DROP degree_id');
        $this->addSql('ALTER TABLE report DROP target_user_id');
    }
}
