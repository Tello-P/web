<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Recuperación de contraseña y baja de cuenta.
 *
 * Hasta ahora un usuario no podía cambiar su contraseña, recuperarla si la
 * olvidaba ni darse de baja: la pantalla de ajustes remitía a un correo de
 * soporte, y sin mailer configurado eso significaba perder la cuenta para
 * siempre y no poder ejercer los derechos de rectificación y supresión
 * (arts. 16 y 17 RGPD) por ninguna vía real.
 *
 * deleted_at marca la baja sin borrar la fila: reviews, comentarios y
 * denuncias la referencian con FK NO ACTION, así que un DELETE físico
 * rompería el histórico de moderación. Los datos personales se sustituyen
 * en su lugar (User::anonymize()).
 */
final class Version20260812220000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Añade token de recuperación de contraseña y marca de baja de cuenta a app_user.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user ADD COLUMN IF NOT EXISTS password_reset_token VARCHAR(64) DEFAULT NULL');
        $this->addSql('ALTER TABLE app_user ADD COLUMN IF NOT EXISTS password_reset_token_expires_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE app_user ADD COLUMN IF NOT EXISTS deleted_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');

        $this->addSql('CREATE UNIQUE INDEX IF NOT EXISTS uniq_app_user_password_reset_token ON app_user (password_reset_token)');

        $this->addSql("COMMENT ON COLUMN app_user.password_reset_token_expires_at IS '(DC2Type:datetime_immutable)'");
        $this->addSql("COMMENT ON COLUMN app_user.deleted_at IS '(DC2Type:datetime_immutable)'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX IF EXISTS uniq_app_user_password_reset_token');
        $this->addSql('ALTER TABLE app_user DROP COLUMN IF EXISTS deleted_at');
        $this->addSql('ALTER TABLE app_user DROP COLUMN IF EXISTS password_reset_token_expires_at');
        $this->addSql('ALTER TABLE app_user DROP COLUMN IF EXISTS password_reset_token');
    }
}
