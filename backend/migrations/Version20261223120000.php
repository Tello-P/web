<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Nuevo modelo de reseña: tres notas obligatorias, curso, asistencia y diez
 * preguntas. Las que coinciden con las antiguas conservan su columna.
 */
final class Version20261223120000 extends AbstractMigration
{
    private const array REMOVED_BOOLEANS = [
        'attendance_mandatory', 'attendance_counts_for_grade', 'many_assignments', 'assignments_weight_more_than_exam',
        'allows_notes_in_exam', 'participation_boosts_grade', 'gives_second_chances', 'follows_fixed_syllabus',
        'repeats_old_exams', 'reuses_old_questions', 'gives_closed_syllabus', 'unexpected_exams',
        'allows_calculator_formula_sheet', 'rounds_up_final_grade', 'saves_partial_grades', 'assignments_boost_grade_alot',
        'has_final_exam', 'can_pass_without_attending', 'extra_points', 'averages_even_if_fail', 'reputation_hard',
        'takes_attendance', 'penalizes_spelling', 'allows_late_submissions', 'requires_tutoring_sessions',
    ];

    public function getDescription(): string
    {
        return 'Reduce las preguntas de la reseña, añade curso, asistencia y publicId, y hace obligatorias las tres notas.';
    }

    public function up(Schema $schema): void
    {
        // Sin las tres notas no es una reseña válida, y no se van a inventar.
        // Solo puede haberlas en bases de desarrollo.
        $incomplete = 'SELECT id FROM review WHERE score_difficulty IS NULL OR score_workload IS NULL';
        $this->addSql("DELETE FROM report WHERE review_id IN ($incomplete)");
        $this->addSql("DELETE FROM review_like WHERE review_id IN ($incomplete)");
        $this->addSql("DELETE FROM review WHERE id IN ($incomplete)");

        foreach (self::REMOVED_BOOLEANS as $column) {
            $this->addSql("ALTER TABLE review DROP COLUMN $column");
        }
        $this->addSql('ALTER TABLE review DROP COLUMN score_exam_difficulty');
        $this->addSql('ALTER TABLE review DROP COLUMN wrong_answer_penalty_amount');
        $this->addSql('ALTER TABLE review DROP COLUMN attendance_frequency');

        $this->addSql('ALTER TABLE review ALTER score_difficulty SET NOT NULL');
        $this->addSql('ALTER TABLE review ALTER score_workload SET NOT NULL');
        $this->addSql('UPDATE review SET wrong_answer_penalty = NULL WHERE exam_is_test IS NOT TRUE');

        $this->addSql('ALTER TABLE review ADD attendance VARCHAR(20) DEFAULT NULL');
        $this->addSql('ALTER TABLE review ADD allows_material_in_exam BOOLEAN DEFAULT NULL');
        $this->addSql('ALTER TABLE review ADD exam_matches_class BOOLEAN DEFAULT NULL');

        // Las reseñas anteriores no preguntaban el curso: el de su fecha.
        $this->addSql('ALTER TABLE review ADD academic_year INT DEFAULT NULL');
        $this->addSql('UPDATE review SET academic_year = EXTRACT(YEAR FROM created_at)::int - CASE WHEN EXTRACT(MONTH FROM created_at) < 9 THEN 1 ELSE 0 END');
        $this->addSql('ALTER TABLE review ALTER academic_year SET NOT NULL');

        // gen_random_uuid() es v4: a diferencia de id (v7), no contiene la hora.
        $this->addSql('ALTER TABLE review ADD public_id UUID DEFAULT NULL');
        $this->addSql('UPDATE review SET public_id = gen_random_uuid()');
        $this->addSql('ALTER TABLE review ALTER public_id SET NOT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_794381C6B5B48B91 ON review (public_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX UNIQ_794381C6B5B48B91');
        foreach (['public_id', 'academic_year', 'exam_matches_class', 'allows_material_in_exam', 'attendance'] as $column) {
            $this->addSql("ALTER TABLE review DROP COLUMN $column");
        }

        $this->addSql('ALTER TABLE review ALTER score_difficulty DROP NOT NULL');
        $this->addSql('ALTER TABLE review ALTER score_workload DROP NOT NULL');

        // Vuelven las columnas, no las respuestas.
        $this->addSql('ALTER TABLE review ADD score_exam_difficulty INT DEFAULT NULL');
        $this->addSql('ALTER TABLE review ADD wrong_answer_penalty_amount VARCHAR(10) DEFAULT NULL');
        $this->addSql('ALTER TABLE review ADD attendance_frequency VARCHAR(50) DEFAULT NULL');
        foreach (self::REMOVED_BOOLEANS as $column) {
            $this->addSql("ALTER TABLE review ADD $column BOOLEAN DEFAULT NULL");
        }
    }
}
