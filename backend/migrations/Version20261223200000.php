<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Cada universidad puede tener varios dominios de correo, con su colectivo, y las
 * cuentas dejan de tener alias. Las cuentas que ya existen toman la universidad
 * del dominio de su correo.
 */
final class Version20261223200000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Dominios de correo por universidad y cuentas sin alias.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE university_domain (id UUID NOT NULL, domain VARCHAR(255) NOT NULL, kind VARCHAR(20) NOT NULL, university_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_2AEE51EBA7A91E0B ON university_domain (domain)');
        $this->addSql('CREATE INDEX IDX_2AEE51EB309D1878 ON university_domain (university_id)');
        $this->addSql('ALTER TABLE university_domain ADD CONSTRAINT FK_2AEE51EB309D1878 FOREIGN KEY (university_id) REFERENCES university (id) ON DELETE CASCADE NOT DEFERRABLE');
        // DISTINCT ON: dos dominios que solo cambian en mayúsculas son el mismo.
        $this->addSql("INSERT INTO university_domain (id, domain, kind, university_id) SELECT DISTINCT ON (lower(email_domain)) gen_random_uuid(), lower(email_domain), 'student', id FROM university ORDER BY lower(email_domain), id");
        $this->addSql('ALTER TABLE university DROP email_domain');
        $this->addSql("UPDATE app_user u SET university_id = d.university_id FROM university_domain d WHERE u.university_id IS NULL AND d.domain = lower(split_part(u.email, '@', 2))");
        $this->addSql('ALTER TABLE app_user DROP username');
    }

    public function down(Schema $schema): void
    {
        // El alias se perdió: se rellena con uno que no dice nada.
        $this->addSql('ALTER TABLE app_user ADD username VARCHAR(50) DEFAULT NULL');
        $this->addSql("UPDATE app_user SET username = 'usuario-' || id");
        $this->addSql('ALTER TABLE app_user ALTER username SET NOT NULL, ALTER username DROP DEFAULT');
        $this->addSql('CREATE UNIQUE INDEX uniq_88bdf3e9f85e0677 ON app_user (username)');

        // Solo cabe un dominio: el de estudiantes si lo hay.
        $this->addSql('ALTER TABLE university ADD email_domain VARCHAR(255) DEFAULT NULL');
        $this->addSql("UPDATE university u SET email_domain = (SELECT domain FROM university_domain d WHERE d.university_id = u.id ORDER BY d.kind = 'student' DESC, d.domain LIMIT 1)");
        $this->addSql("UPDATE university SET email_domain = 'sin-dominio-' || id WHERE email_domain IS NULL");
        $this->addSql('ALTER TABLE university ALTER email_domain SET NOT NULL, ALTER email_domain DROP DEFAULT');
        $this->addSql('CREATE UNIQUE INDEX uniq_a07a85ecda33cdfb ON university (email_domain)');
        $this->addSql('DROP TABLE university_domain');
    }
}
