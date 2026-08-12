<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Repone los índices que Version20260625191333 eliminó sin querer: era un
 * diff autogenerado y aceptado tal cual ("this up() migration is
 * auto-generated, please modify it to your needs"), y Doctrine propone
 * borrar todo índice que no encuentra declarado en las entidades. Se
 * llevó por delante:
 *
 * - idx_professor_name_trgm: el índice GIN trigram del que depende la
 *   búsqueda de duplicados (ProfessorSearchProvider). Ojo, el down() de
 *   aquella migración lo recreaba SIN gin_trgm_ops, que es justo el error
 *   contra el que avisaba el comentario de Version20260618101940.
 * - idx_professor_status: filtrado del listado público por estado.
 * - uniq_report_pending_professor / uniq_report_pending_review: los índices
 *   únicos parciales que impiden que el mismo usuario denuncie el mismo
 *   contenido dos veces mientras la primera denuncia sigue pendiente. Sin
 *   ellos, ReportProcessor nunca llegaba a capturar la
 *   UniqueConstraintViolationException y un solo usuario podía inundar la
 *   cola de moderación con denuncias repetidas — el propio Report.php
 *   describe ese índice como "la ÚNICA barrera real".
 *
 * Además se añaden los tres índices que nunca existieron: ReportProcessor
 * acepta denuncias sobre asignatura, grado y usuario desde Sprint 5, pero
 * solo review y professor estaban protegidos contra el duplicado.
 *
 * pg_trgm se crea aquí con IF NOT EXISTS en vez de darlo por hecho: en
 * local lo instala docker/init-pgtrgm.sql, pero en CI y en cualquier
 * PostgreSQL gestionado no hay quien lo ejecute.
 */
final class Version20260812200000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Repone los índices borrados por el diff autogenerado de Version20260625191333 (trigram, status y únicos parciales de report) y cubre los tres tipos de denuncia que no tenían índice.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE EXTENSION IF NOT EXISTS pg_trgm');

        $this->addSql('CREATE INDEX IF NOT EXISTS idx_professor_name_trgm ON professor USING gin (full_name gin_trgm_ops)');
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_professor_status ON professor (status)');

        foreach (['review', 'professor', 'subject', 'degree', 'target_user'] as $target) {
            $this->addSql(sprintf(
                "CREATE UNIQUE INDEX IF NOT EXISTS uniq_report_pending_%s ON report (reporter_id, %s_id) WHERE (status = 'pending' AND %s_id IS NOT NULL)",
                $target,
                $target,
                $target,
            ));
        }
    }

    public function down(Schema $schema): void
    {
        foreach (['review', 'professor', 'subject', 'degree', 'target_user'] as $target) {
            $this->addSql(sprintf('DROP INDEX IF EXISTS uniq_report_pending_%s', $target));
        }

        $this->addSql('DROP INDEX IF EXISTS idx_professor_status');
        $this->addSql('DROP INDEX IF EXISTS idx_professor_name_trgm');
    }
}
