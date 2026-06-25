<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260625220000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Amplía chk_report_exactly_one_target para incluir subject_id, degree_id y target_user_id';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE report DROP CONSTRAINT chk_report_exactly_one_target');
        $this->addSql('ALTER TABLE report ADD CONSTRAINT chk_report_exactly_one_target CHECK (
            (
                (review_id       IS NOT NULL)::integer +
                (professor_id    IS NOT NULL)::integer +
                (subject_id      IS NOT NULL)::integer +
                (degree_id       IS NOT NULL)::integer +
                (target_user_id  IS NOT NULL)::integer
            ) = 1
        )');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE report DROP CONSTRAINT chk_report_exactly_one_target');
        $this->addSql('ALTER TABLE report ADD CONSTRAINT chk_report_exactly_one_target CHECK (
            ((review_id IS NOT NULL)::integer + (professor_id IS NOT NULL)::integer) = 1
        )');
    }
}
