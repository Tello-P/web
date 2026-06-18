<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
// I3.4: review_comment y review_like. Se eliminó del diff autogenerado el
// DROP INDEX espurio sobre idx_professor_name_trgm (mismo caso ya
// documentado en Version20260618105748 y Version20260618102130).
final class Version20260618135908 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql(<<<'SQL'
            CREATE TABLE review_comment (
              id UUID NOT NULL,
              content TEXT NOT NULL,
              created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
              review_id UUID NOT NULL,
              user_id UUID NOT NULL,
              PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE INDEX IDX_F9AE69B3E2E969B ON review_comment (review_id)');
        $this->addSql('CREATE INDEX IDX_F9AE69BA76ED395 ON review_comment (user_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE review_like (
              id UUID NOT NULL,
              created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
              review_id UUID NOT NULL,
              user_id UUID NOT NULL,
              PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE INDEX IDX_4ED70DAB3E2E969B ON review_like (review_id)');
        $this->addSql('CREATE INDEX IDX_4ED70DABA76ED395 ON review_like (user_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_review_like_review_user ON review_like (review_id, user_id)');
        $this->addSql(<<<'SQL'
            ALTER TABLE
              review_comment
            ADD
              CONSTRAINT FK_F9AE69B3E2E969B FOREIGN KEY (review_id) REFERENCES review (id) ON DELETE NO ACTION NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
              review_comment
            ADD
              CONSTRAINT FK_F9AE69BA76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
              review_like
            ADD
              CONSTRAINT FK_4ED70DAB3E2E969B FOREIGN KEY (review_id) REFERENCES review (id) ON DELETE NO ACTION NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
              review_like
            ADD
              CONSTRAINT FK_4ED70DABA76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE NO ACTION NOT DEFERRABLE
        SQL);
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE review_comment DROP CONSTRAINT FK_F9AE69B3E2E969B');
        $this->addSql('ALTER TABLE review_comment DROP CONSTRAINT FK_F9AE69BA76ED395');
        $this->addSql('ALTER TABLE review_like DROP CONSTRAINT FK_4ED70DAB3E2E969B');
        $this->addSql('ALTER TABLE review_like DROP CONSTRAINT FK_4ED70DABA76ED395');
        $this->addSql('DROP TABLE review_comment');
        $this->addSql('DROP TABLE review_like');
    }
}
