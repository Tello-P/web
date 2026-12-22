<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Repone la tabla que eliminó Version20260625000001: las reseñas vuelven a
 * llevar etiquetas del catálogo review_tag, que nunca se llegó a borrar.
 */
final class Version20261222200000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Reengancha las etiquetas a las reseñas: tabla de unión review_tag_pivot.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE review_tag_pivot (review_id UUID NOT NULL, review_tag_id UUID NOT NULL, PRIMARY KEY (review_id, review_tag_id))');
        $this->addSql('CREATE INDEX IDX_29B2FBF33E2E969B ON review_tag_pivot (review_id)');
        $this->addSql('CREATE INDEX IDX_29B2FBF330A424D1 ON review_tag_pivot (review_tag_id)');
        $this->addSql('ALTER TABLE review_tag_pivot ADD CONSTRAINT FK_29B2FBF33E2E969B FOREIGN KEY (review_id) REFERENCES review (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE review_tag_pivot ADD CONSTRAINT FK_29B2FBF330A424D1 FOREIGN KEY (review_tag_id) REFERENCES review_tag (id) ON DELETE NO ACTION NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE review_tag_pivot');
    }
}
