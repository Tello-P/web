<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * El agregado pasa del docente a la pareja docente-asignatura, que es la unidad
 * a la que se aplica el mínimo de reseñas, y la pareja gana la réplica del
 * docente. En ambos sentidos se recalcula desde las reseñas.
 */
final class Version20261223130000 extends AbstractMigration
{
    private const string COUNTS = "r.deleted_at IS NULL AND r.status = 'published' AND r.excluded_from_aggregate = false";

    public function getDescription(): string
    {
        return 'Mueve el agregado de professor a professor_subject y añade la réplica del docente.';
    }

    public function up(Schema $schema): void
    {
        // Las reseñas ocultas de cuentas ya suspendidas también quedan excluidas.
        $this->addSql('UPDATE review r SET excluded_from_aggregate = true FROM app_user u WHERE u.id = r.user_id AND u.is_banned = true');

        $this->addSql('ALTER TABLE professor_subject ADD review_count INT DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE professor_subject ADD sum_score_global INT DEFAULT 0 NOT NULL');
        $this->addSql(
            'UPDATE professor_subject ps SET review_count = a.n, sum_score_global = a.total
               FROM (SELECT r.professor_subject_id AS id, COUNT(*) AS n, SUM(r.score_global) AS total
                       FROM review r WHERE '.self::COUNTS.' GROUP BY r.professor_subject_id) a
              WHERE a.id = ps.id',
        );

        $this->addSql('ALTER TABLE professor DROP COLUMN sum_score_global');
        $this->addSql('ALTER TABLE professor DROP COLUMN review_count');
        $this->addSql('ALTER TABLE professor DROP COLUMN global_rating_cache');

        $this->addSql('ALTER TABLE professor_subject ADD reply_text TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE professor_subject ADD reply_published_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE professor_subject ADD reply_published_by_id UUID DEFAULT NULL');
        $this->addSql('CREATE INDEX IDX_A4E1512EC51A3C3D ON professor_subject (reply_published_by_id)');
        $this->addSql('ALTER TABLE professor_subject ADD CONSTRAINT FK_A4E1512EC51A3C3D FOREIGN KEY (reply_published_by_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE professor_subject DROP CONSTRAINT FK_A4E1512EC51A3C3D');
        $this->addSql('DROP INDEX IDX_A4E1512EC51A3C3D');
        foreach (['reply_published_by_id', 'reply_published_at', 'reply_text', 'sum_score_global', 'review_count'] as $column) {
            $this->addSql("ALTER TABLE professor_subject DROP COLUMN $column");
        }

        $this->addSql('ALTER TABLE professor ADD sum_score_global INT DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE professor ADD review_count INT DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE professor ADD global_rating_cache DOUBLE PRECISION DEFAULT 0 NOT NULL');
        $this->addSql(
            'UPDATE professor p SET review_count = a.n, sum_score_global = a.total, global_rating_cache = a.total::float / a.n
               FROM (SELECT ps.professor_id AS id, COUNT(*) AS n, SUM(r.score_global) AS total
                       FROM review r JOIN professor_subject ps ON ps.id = r.professor_subject_id
                      WHERE '.self::COUNTS.' GROUP BY ps.professor_id) a
              WHERE a.id = p.id',
        );
        foreach (['sum_score_global', 'review_count', 'global_rating_cache'] as $column) {
            $this->addSql("ALTER TABLE professor ALTER $column DROP DEFAULT");
        }
    }
}
