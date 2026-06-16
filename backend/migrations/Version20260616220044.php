<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260616220044 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE university (id UUID NOT NULL, name VARCHAR(255) NOT NULL, email_domain VARCHAR(255) NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_A07A85ECDA33CDFB ON university (email_domain)');
        $this->addSql('ALTER TABLE app_user ADD verification_token VARCHAR(64) DEFAULT NULL');
        $this->addSql('ALTER TABLE app_user ADD verification_token_expires_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_88BDF3E9C1CC006B ON app_user (verification_token)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE university');
        $this->addSql('DROP INDEX UNIQ_88BDF3E9C1CC006B');
        $this->addSql('ALTER TABLE app_user DROP verification_token');
        $this->addSql('ALTER TABLE app_user DROP verification_token_expires_at');
    }
}
