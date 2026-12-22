<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Cada cuenta pertenece a una universidad: solo se puede reseñar en la propia. */
final class Version20261223100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Añade app_user.university_id.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user ADD university_id UUID DEFAULT NULL');
        $this->addSql('CREATE INDEX IDX_88BDF3E9309D1878 ON app_user (university_id)');
        $this->addSql('ALTER TABLE app_user ADD CONSTRAINT FK_88BDF3E9309D1878 FOREIGN KEY (university_id) REFERENCES university (id) ON DELETE NO ACTION NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user DROP CONSTRAINT FK_88BDF3E9309D1878');
        $this->addSql('DROP INDEX IDX_88BDF3E9309D1878');
        $this->addSql('ALTER TABLE app_user DROP university_id');
    }
}
