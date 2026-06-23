<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

// Sprint 5, I5.3: catálogo cerrado de tags + tabla de unión con Review.
//
// NOTA OPERATIVA (igual que en migraciones anteriores que tocan `professor`):
// se eliminó del diff autogenerado el `DROP INDEX idx_professor_status` y
// `idx_professor_name_trgm` espurios — Doctrine no conoce esos índices
// porque no están en los atributos de la entidad.
final class Version20260623082657 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'I5.3: review_tag + review_tag_pivot (N-N con review, FK NO ACTION hacia review_tag).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE review_tag_pivot (review_id UUID NOT NULL, review_tag_id UUID NOT NULL, PRIMARY KEY (review_id, review_tag_id))');
        $this->addSql('CREATE INDEX IDX_29B2FBF33E2E969B ON review_tag_pivot (review_id)');
        $this->addSql('CREATE INDEX IDX_29B2FBF330A424D1 ON review_tag_pivot (review_tag_id)');
        $this->addSql('CREATE TABLE review_tag (id UUID NOT NULL, name VARCHAR(100) NOT NULL, active BOOLEAN NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_FBEBB4A5E237E06 ON review_tag (name)');
        $this->addSql('ALTER TABLE review_tag_pivot ADD CONSTRAINT FK_29B2FBF33E2E969B FOREIGN KEY (review_id) REFERENCES review (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE review_tag_pivot ADD CONSTRAINT FK_29B2FBF330A424D1 FOREIGN KEY (review_tag_id) REFERENCES review_tag (id) ON DELETE NO ACTION NOT DEFERRABLE');

        // Seed del catálogo base (gen_random_uuid() es nativo desde PG13, sin
        // pgcrypto): mismos nombres de ejemplo que cita el plan de Sprint 5.
        foreach ([
            'corrige duro',
            'asistencia obligatoria',
            'explica bien',
            'examenes dificiles',
            'sube nota por participacion',
        ] as $name) {
            $this->addSql('INSERT INTO review_tag (id, name, active) VALUES (gen_random_uuid(), :name, true)', ['name' => $name]);
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE review_tag_pivot DROP CONSTRAINT FK_29B2FBF33E2E969B');
        $this->addSql('ALTER TABLE review_tag_pivot DROP CONSTRAINT FK_29B2FBF330A424D1');
        $this->addSql('DROP TABLE review_tag_pivot');
        $this->addSql('DROP TABLE review_tag');
    }
}
