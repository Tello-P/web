<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Los comentarios pasan a ser moderables y denunciables.
 *
 * Son el único texto libre público que queda en el producto (las reseñas son
 * puntuaciones y booleanos desde Version20260625000001) y hasta ahora eran
 * también lo único sin ninguna defensa: no se podían denunciar —Report
 * aceptaba reseña, profesor, asignatura, grado y usuario, pero no
 * comentario—, no tenían estado de moderación (la única herramienta del
 * admin era el borrado duro) ni límite de longitud.
 *
 * - review_comment.status: published/hidden, igual que review.status.
 * - report.review_comment_id: nuevo objetivo de denuncia, con su índice
 *   único parcial contra el duplicado mientras la denuncia sigue pendiente,
 *   igual que el resto de objetivos.
 */
final class Version20260812210000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Añade estado de moderación a review_comment y permite denunciar comentarios.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE review_comment ADD COLUMN IF NOT EXISTS status VARCHAR(20) NOT NULL DEFAULT 'published'");

        $this->addSql('ALTER TABLE report ADD COLUMN IF NOT EXISTS review_comment_id UUID DEFAULT NULL');
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_report_review_comment ON report (review_comment_id)');

        // NO ACTION como el resto de FKs de report: una denuncia resuelta es
        // registro de auditoría y no debe desaparecer ni bloquear en cascada.
        $this->addSql('ALTER TABLE report ADD CONSTRAINT fk_report_review_comment FOREIGN KEY (review_comment_id) REFERENCES review_comment (id) ON DELETE NO ACTION NOT DEFERRABLE INITIALLY IMMEDIATE');

        $this->addSql("CREATE UNIQUE INDEX IF NOT EXISTS uniq_report_pending_review_comment ON report (reporter_id, review_comment_id) WHERE (status = 'pending' AND review_comment_id IS NOT NULL)");

        // El CHECK de "exactamente un objetivo" (Sprint 5, I5.1) tiene que
        // contar también el nuevo, o la garantía dura de base de datos se
        // queda coja justo en el objetivo recién añadido.
        $this->addSql('ALTER TABLE report DROP CONSTRAINT IF EXISTS chk_report_exactly_one_target');
        $this->addSql(
            'ALTER TABLE report ADD CONSTRAINT chk_report_exactly_one_target CHECK ('
            .'(CASE WHEN review_id IS NOT NULL THEN 1 ELSE 0 END)'
            .' + (CASE WHEN review_comment_id IS NOT NULL THEN 1 ELSE 0 END)'
            .' + (CASE WHEN professor_id IS NOT NULL THEN 1 ELSE 0 END)'
            .' + (CASE WHEN subject_id IS NOT NULL THEN 1 ELSE 0 END)'
            .' + (CASE WHEN degree_id IS NOT NULL THEN 1 ELSE 0 END)'
            .' + (CASE WHEN target_user_id IS NOT NULL THEN 1 ELSE 0 END) = 1)',
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE report DROP CONSTRAINT IF EXISTS chk_report_exactly_one_target');
        $this->addSql('DROP INDEX IF EXISTS uniq_report_pending_review_comment');
        $this->addSql('ALTER TABLE report DROP CONSTRAINT IF EXISTS fk_report_review_comment');
        $this->addSql('DROP INDEX IF EXISTS idx_report_review_comment');
        $this->addSql('ALTER TABLE report DROP COLUMN IF EXISTS review_comment_id');
        $this->addSql('ALTER TABLE review_comment DROP COLUMN IF EXISTS status');
    }
}
