<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Denuncias sin cuenta y con contacto opcional. Dejan de poder denunciarse
 * comentarios y usuarios. Los índices parciales uniq_report_pending_* de lo que
 * sigue siendo denunciable no se tocan.
 *
 * Los IF EXISTS no son descuido: la migración que retira los comentarios puede
 * haberse llevado ya la columna.
 */
final class Version20261223220000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Denuncias anónimas con contacto; fuera comentarios y usuarios como objetivo.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE report DROP CONSTRAINT IF EXISTS chk_report_exactly_one_target');
        $this->addSql('DELETE FROM report WHERE num_nonnulls(professor_id, subject_id, degree_id, review_id) <> 1');
        $this->addSql('ALTER TABLE report DROP COLUMN IF EXISTS review_comment_id');
        $this->addSql('ALTER TABLE report DROP COLUMN target_user_id');
        $this->addSql('ALTER TABLE report ADD CONSTRAINT chk_report_exactly_one_target CHECK (num_nonnulls(professor_id, subject_id, degree_id, review_id) = 1)');
        $this->addSql('ALTER TABLE report ALTER reporter_id DROP NOT NULL');
        $this->addSql('ALTER TABLE report ADD contact_email VARCHAR(180) DEFAULT NULL');
        $this->addSql("UPDATE report SET reason = CASE reason WHEN 'nombre_incorrecto' THEN 'wrong_data' WHEN 'nombre_inapropiado' THEN 'inappropriate' WHEN 'lenguaje_inapropiado' THEN 'inappropriate' ELSE 'other' END");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("UPDATE report SET reason = CASE reason WHEN 'wrong_data' THEN 'nombre_incorrecto' WHEN 'inappropriate' THEN 'nombre_inapropiado' ELSE 'otro' END");
        $this->addSql('ALTER TABLE report DROP contact_email');
        // Antes no se podía denunciar sin cuenta: esas filas no caben.
        $this->addSql('DELETE FROM report WHERE reporter_id IS NULL');
        $this->addSql('ALTER TABLE report ALTER reporter_id SET NOT NULL');

        $this->addSql('ALTER TABLE report ADD target_user_id UUID DEFAULT NULL');
        $this->addSql('ALTER TABLE report ADD CONSTRAINT FK_C42F77846C066AFE FOREIGN KEY (target_user_id) REFERENCES app_user (id) ON DELETE NO ACTION NOT DEFERRABLE');
        $this->addSql('CREATE INDEX IDX_C42F77846C066AFE ON report (target_user_id)');
        $this->addSql("CREATE UNIQUE INDEX uniq_report_pending_target_user ON report (reporter_id, target_user_id) WHERE (status = 'pending' AND target_user_id IS NOT NULL)");

        // Sin la tabla, los comentarios se retiraron en una migración anterior: es
        // esa la que repone la columna al deshacerse.
        $targets = 'review_id, professor_id, subject_id, degree_id, target_user_id';
        if ($this->connection->createSchemaManager()->tablesExist(['review_comment'])) {
            $targets .= ', review_comment_id';
            $this->addSql('ALTER TABLE report ADD review_comment_id UUID DEFAULT NULL');
            $this->addSql('CREATE INDEX idx_report_review_comment ON report (review_comment_id)');
            $this->addSql("CREATE UNIQUE INDEX uniq_report_pending_review_comment ON report (reporter_id, review_comment_id) WHERE (status = 'pending' AND review_comment_id IS NOT NULL)");
            $this->addSql('ALTER TABLE report ADD CONSTRAINT fk_report_review_comment FOREIGN KEY (review_comment_id) REFERENCES review_comment (id) ON DELETE NO ACTION NOT DEFERRABLE');
        }

        $this->addSql('ALTER TABLE report DROP CONSTRAINT chk_report_exactly_one_target');
        $this->addSql(sprintf('ALTER TABLE report ADD CONSTRAINT chk_report_exactly_one_target CHECK (num_nonnulls(%s) = 1)', $targets));
    }
}
