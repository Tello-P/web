<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Universidad de cada cuenta: se fija en el alta y decide dónde puede reseñar.
 */
final class Version20261223100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Añade la universidad a app_user.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user ADD university_id UUID DEFAULT NULL');
        $this->addSql('ALTER TABLE app_user ADD CONSTRAINT FK_88BDF3E9309D1878 FOREIGN KEY (university_id) REFERENCES university (id) ON DELETE NO ACTION NOT DEFERRABLE');
        $this->addSql('CREATE INDEX IDX_88BDF3E9309D1878 ON app_user (university_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user DROP CONSTRAINT FK_88BDF3E9309D1878');
        $this->addSql('DROP INDEX IDX_88BDF3E9309D1878');
        $this->addSql('ALTER TABLE app_user DROP university_id');
    }
}
