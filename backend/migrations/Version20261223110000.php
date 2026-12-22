<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Retira los comentarios de reseña: ningún texto escrito por un usuario es
 * público. Los índices uniq_report_pending_* del resto de objetivos no se tocan.
 */
final class Version20261223110000 extends AbstractMigration
{
    private const array TARGETS = ['review_id', 'professor_id', 'subject_id', 'degree_id', 'target_user_id'];

    public function getDescription(): string
    {
        return 'Elimina review_comment y las denuncias sobre comentarios.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('DELETE FROM report WHERE review_comment_id IS NOT NULL');
        $this->addSql('ALTER TABLE report DROP CONSTRAINT chk_report_exactly_one_target');
        $this->addSql('DROP INDEX uniq_report_pending_review_comment');
        $this->addSql('DROP INDEX idx_report_review_comment');
        $this->addSql('ALTER TABLE report DROP CONSTRAINT fk_report_review_comment');
        $this->addSql('ALTER TABLE report DROP COLUMN review_comment_id');
        $this->addSql($this->oneTargetCheck(self::TARGETS));
        $this->addSql('DROP TABLE review_comment');
    }

    public function down(Schema $schema): void
    {
        $this->addSql("CREATE TABLE review_comment (id UUID NOT NULL, content TEXT NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, review_id UUID NOT NULL, user_id UUID NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'published', PRIMARY KEY (id))");
        $this->addSql('CREATE INDEX IDX_F9AE69B3E2E969B ON review_comment (review_id)');
        $this->addSql('CREATE INDEX IDX_F9AE69BA76ED395 ON review_comment (user_id)');
        $this->addSql('ALTER TABLE review_comment ADD CONSTRAINT FK_F9AE69B3E2E969B FOREIGN KEY (review_id) REFERENCES review (id) ON DELETE NO ACTION NOT DEFERRABLE');
        $this->addSql('ALTER TABLE review_comment ADD CONSTRAINT FK_F9AE69BA76ED395 FOREIGN KEY (user_id) REFERENCES app_user (id) ON DELETE NO ACTION NOT DEFERRABLE');

        $this->addSql('ALTER TABLE report DROP CONSTRAINT chk_report_exactly_one_target');
        $this->addSql('ALTER TABLE report ADD review_comment_id UUID DEFAULT NULL');
        $this->addSql('CREATE INDEX idx_report_review_comment ON report (review_comment_id)');
        $this->addSql('ALTER TABLE report ADD CONSTRAINT fk_report_review_comment FOREIGN KEY (review_comment_id) REFERENCES review_comment (id) ON DELETE NO ACTION NOT DEFERRABLE');
        $this->addSql("CREATE UNIQUE INDEX uniq_report_pending_review_comment ON report (reporter_id, review_comment_id) WHERE (status = 'pending' AND review_comment_id IS NOT NULL)");
        $this->addSql($this->oneTargetCheck(['review_comment_id', ...self::TARGETS]));
    }

    /**
     * @param list<string> $columns
     */
    private function oneTargetCheck(array $columns): string
    {
        $terms = array_map(static fn (string $c): string => sprintf('(%s IS NOT NULL)::integer', $c), $columns);

        return sprintf('ALTER TABLE report ADD CONSTRAINT chk_report_exactly_one_target CHECK (%s = 1)', implode(' + ', $terms));
    }
}
