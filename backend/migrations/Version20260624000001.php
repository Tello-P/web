<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

// Sprint 6+: columna needs_review en professor.
// Los profesores ahora nacen Published (activos de inmediato). needs_review=true
// indica que fue creado por un ROLE_USER y está pendiente de revisión por el
// admin. DEFAULT FALSE para filas existentes (no generan trabajo de revisión).
final class Version20260624000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Añade needs_review a professor; los profesores nacen Published.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE professor ADD needs_review BOOLEAN NOT NULL DEFAULT FALSE');
        // Actualizar status de los profesores pending existentes a published
        // para que el cambio sea coherente con el nuevo flujo.
        // Los que ya estaban en pending pasan a published+needsReview=true
        // (ya eran visibles en la cola de moderación, ahora también en público).
        $this->addSql("UPDATE professor SET status = 'published', needs_review = TRUE WHERE status = 'pending'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE professor DROP COLUMN needs_review');
        $this->addSql("UPDATE professor SET status = 'pending' WHERE needs_review = TRUE");
    }
}
