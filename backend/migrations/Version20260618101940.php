<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
// I2.2: tabla professor + índice GIN trigram sobre full_name (uso real en
// Sprint 4, I4.3, detección de duplicados). pg_trgm ya está habilitado
// desde Sprint 0 (I0.1), sin CREATE EXTENSION aquí.
//
// NOTA OPERATIVA: Doctrine no conoce índices GIN con operator class
// (gin_trgm_ops) porque no están en los atributos de la entidad. Cualquier
// `doctrine:migrations:diff` futuro que toque la tabla `professor` puede
// proponer un `DROP INDEX idx_professor_name_trgm` espurio — revisar a
// mano y descartar esa línea si aparece.
final class Version20260618101940 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE professor (id UUID NOT NULL, full_name VARCHAR(100) NOT NULL, status VARCHAR(20) NOT NULL, sum_score_global INT NOT NULL, review_count INT NOT NULL, global_rating_cache DOUBLE PRECISION NOT NULL, is_claimed BOOLEAN NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX idx_professor_name_trgm ON professor USING gin (full_name gin_trgm_ops)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP INDEX idx_professor_name_trgm');
        $this->addSql('DROP TABLE professor');
    }
}
