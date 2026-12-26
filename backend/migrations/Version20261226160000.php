<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261226160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Solicitudes de datos: de quién son, cuenta asociada y correo confirmado.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE data_request ADD data_subject VARCHAR(20) DEFAULT 'professor' NOT NULL");
        $this->addSql('ALTER TABLE data_request ADD about VARCHAR(500) DEFAULT NULL');
        $this->addSql('ALTER TABLE data_request ADD account_id UUID DEFAULT NULL');
        $this->addSql('ALTER TABLE data_request ADD email_confirmed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE data_request ADD email_token_hash VARCHAR(64) DEFAULT NULL');
        $this->addSql('ALTER TABLE data_request ADD email_domain_id UUID DEFAULT NULL');
        // Las que ya tenían la identidad acreditada no pueden confirmar un correo que nunca se envió.
        $this->addSql('UPDATE data_request SET email_confirmed_at = identity_verified_at WHERE identity_verified_at IS NOT NULL');
        $this->addSql('ALTER TABLE data_request ADD CONSTRAINT FK_5F9CD96E9B6B5FBA FOREIGN KEY (account_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE data_request ADD CONSTRAINT FK_5F9CD96E1E5491CE FOREIGN KEY (email_domain_id) REFERENCES university_domain (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('CREATE INDEX IDX_5F9CD96E9B6B5FBA ON data_request (account_id)');
        $this->addSql('CREATE INDEX IDX_5F9CD96E1E5491CE ON data_request (email_domain_id)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_5F9CD96E1F0FA505 ON data_request (email_token_hash)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE data_request DROP data_subject, DROP about, DROP account_id, DROP email_confirmed_at, DROP email_token_hash, DROP email_domain_id');
    }
}
