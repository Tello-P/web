<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
// I2.1: jerarquía académica University -> Degree -> Subject. FK con
// ON DELETE NO ACTION (no RESTRICT: ver App\Entity\Degree::$university
// para por qué — NO ACTION es la única opción cuyo SQLSTATE de violación
// Doctrine traduce a una excepción mapeable a 409).
final class Version20260618101458 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE degree (id UUID NOT NULL, name VARCHAR(255) NOT NULL, university_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_A7A36D63309D1878 ON degree (university_id)');
        $this->addSql('CREATE TABLE subject (id UUID NOT NULL, name VARCHAR(255) NOT NULL, year INT NOT NULL, degree_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX IDX_FBCE3E7AB35C5756 ON subject (degree_id)');
        $this->addSql('ALTER TABLE degree ADD CONSTRAINT FK_A7A36D63309D1878 FOREIGN KEY (university_id) REFERENCES university (id) ON DELETE NO ACTION NOT DEFERRABLE');
        $this->addSql('ALTER TABLE subject ADD CONSTRAINT FK_FBCE3E7AB35C5756 FOREIGN KEY (degree_id) REFERENCES degree (id) ON DELETE NO ACTION NOT DEFERRABLE');
        $this->addSql('ALTER TABLE university ADD acronym VARCHAR(20) NOT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE degree DROP CONSTRAINT FK_A7A36D63309D1878');
        $this->addSql('ALTER TABLE subject DROP CONSTRAINT FK_FBCE3E7AB35C5756');
        $this->addSql('DROP TABLE degree');
        $this->addSql('DROP TABLE subject');
        $this->addSql('ALTER TABLE university DROP acronym');
    }
}
