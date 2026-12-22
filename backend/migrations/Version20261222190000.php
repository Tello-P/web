<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * El índice único de review contaba también las filas con borrado lógico: quien
 * borraba su reseña recibía un 409 para siempre al intentar publicar otra.
 */
final class Version20261222190000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'La unicidad usuario + profesor-asignatura solo afecta a reseñas no borradas.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('DROP INDEX uniq_user_professor_subject');
        $this->addSql('CREATE UNIQUE INDEX uniq_user_professor_subject ON review (user_id, professor_subject_id) WHERE (deleted_at IS NULL)');
    }

    public function down(Schema $schema): void
    {
        // Falla si ya hay parejas repetidas por reseñas borradas: no se
        // eliminan datos para poder deshacer la migración.
        $this->addSql('DROP INDEX uniq_user_professor_subject');
        $this->addSql('CREATE UNIQUE INDEX uniq_user_professor_subject ON review (user_id, professor_subject_id)');
    }
}
