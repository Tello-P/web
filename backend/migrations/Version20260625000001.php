<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260625000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Rediseño del modelo de reseña: elimina score_ease, score_learning, description, tips, academic_year y la tabla pivot de tags; añade 35+ campos estructurados opcionales.';
    }

    public function up(Schema $schema): void
    {
        // Eliminar pivot de tags (ya no se usa en el modelo de reseña)
        $this->addSql('DROP TABLE IF EXISTS review_tag_pivot');

        // Eliminar columnas antiguas
        $this->addSql('ALTER TABLE review DROP COLUMN IF EXISTS score_ease');
        $this->addSql('ALTER TABLE review DROP COLUMN IF EXISTS score_learning');
        $this->addSql('ALTER TABLE review DROP COLUMN IF EXISTS description');
        $this->addSql('ALTER TABLE review DROP COLUMN IF EXISTS tips');
        $this->addSql('ALTER TABLE review DROP COLUMN IF EXISTS academic_year');

        // Puntuaciones opcionales (1–5)
        $this->addSql('ALTER TABLE review ADD COLUMN IF NOT EXISTS score_difficulty SMALLINT DEFAULT NULL');
        $this->addSql('ALTER TABLE review ADD COLUMN IF NOT EXISTS score_workload SMALLINT DEFAULT NULL');
        $this->addSql('ALTER TABLE review ADD COLUMN IF NOT EXISTS score_exam_difficulty SMALLINT DEFAULT NULL');

        // General
        $this->addSql('ALTER TABLE review ADD COLUMN IF NOT EXISTS attendance_mandatory BOOLEAN DEFAULT NULL');
        $this->addSql('ALTER TABLE review ADD COLUMN IF NOT EXISTS attendance_counts_for_grade BOOLEAN DEFAULT NULL');
        $this->addSql('ALTER TABLE review ADD COLUMN IF NOT EXISTS many_assignments BOOLEAN DEFAULT NULL');
        $this->addSql('ALTER TABLE review ADD COLUMN IF NOT EXISTS assignments_weight_more_than_exam BOOLEAN DEFAULT NULL');
        $this->addSql('ALTER TABLE review ADD COLUMN IF NOT EXISTS allows_notes_in_exam BOOLEAN DEFAULT NULL');
        $this->addSql('ALTER TABLE review ADD COLUMN IF NOT EXISTS participation_boosts_grade BOOLEAN DEFAULT NULL');
        $this->addSql('ALTER TABLE review ADD COLUMN IF NOT EXISTS explains_well BOOLEAN DEFAULT NULL');
        $this->addSql('ALTER TABLE review ADD COLUMN IF NOT EXISTS accessible BOOLEAN DEFAULT NULL');
        $this->addSql('ALTER TABLE review ADD COLUMN IF NOT EXISTS exam_is_test BOOLEAN DEFAULT NULL');
        $this->addSql('ALTER TABLE review ADD COLUMN IF NOT EXISTS gives_second_chances BOOLEAN DEFAULT NULL');
        $this->addSql('ALTER TABLE review ADD COLUMN IF NOT EXISTS follows_fixed_syllabus BOOLEAN DEFAULT NULL');
        $this->addSql('ALTER TABLE review ADD COLUMN IF NOT EXISTS grades_quickly BOOLEAN DEFAULT NULL');

        // Exámenes
        $this->addSql('ALTER TABLE review ADD COLUMN IF NOT EXISTS repeats_old_exams BOOLEAN DEFAULT NULL');
        $this->addSql('ALTER TABLE review ADD COLUMN IF NOT EXISTS wrong_answer_penalty BOOLEAN DEFAULT NULL');
        $this->addSql('ALTER TABLE review ADD COLUMN IF NOT EXISTS wrong_answer_penalty_amount VARCHAR(10) DEFAULT NULL');
        $this->addSql('ALTER TABLE review ADD COLUMN IF NOT EXISTS reuses_old_questions BOOLEAN DEFAULT NULL');
        $this->addSql('ALTER TABLE review ADD COLUMN IF NOT EXISTS gives_closed_syllabus BOOLEAN DEFAULT NULL');
        $this->addSql('ALTER TABLE review ADD COLUMN IF NOT EXISTS unexpected_exams BOOLEAN DEFAULT NULL');
        $this->addSql('ALTER TABLE review ADD COLUMN IF NOT EXISTS shares_sample_exams BOOLEAN DEFAULT NULL');
        $this->addSql('ALTER TABLE review ADD COLUMN IF NOT EXISTS allows_calculator_formula_sheet BOOLEAN DEFAULT NULL');
        $this->addSql('ALTER TABLE review ADD COLUMN IF NOT EXISTS rounds_up_final_grade BOOLEAN DEFAULT NULL');

        // Trucos para aprobar
        $this->addSql('ALTER TABLE review ADD COLUMN IF NOT EXISTS has_partial_exams BOOLEAN DEFAULT NULL');
        $this->addSql('ALTER TABLE review ADD COLUMN IF NOT EXISTS saves_partial_grades BOOLEAN DEFAULT NULL');
        $this->addSql('ALTER TABLE review ADD COLUMN IF NOT EXISTS assignments_boost_grade_a_lot BOOLEAN DEFAULT NULL');
        $this->addSql('ALTER TABLE review ADD COLUMN IF NOT EXISTS has_final_exam BOOLEAN DEFAULT NULL');
        $this->addSql('ALTER TABLE review ADD COLUMN IF NOT EXISTS can_pass_without_attending BOOLEAN DEFAULT NULL');
        $this->addSql('ALTER TABLE review ADD COLUMN IF NOT EXISTS extra_points BOOLEAN DEFAULT NULL');
        $this->addSql('ALTER TABLE review ADD COLUMN IF NOT EXISTS averages_even_if_fail BOOLEAN DEFAULT NULL');
        $this->addSql('ALTER TABLE review ADD COLUMN IF NOT EXISTS reputation_hard BOOLEAN DEFAULT NULL');

        // Logística
        $this->addSql('ALTER TABLE review ADD COLUMN IF NOT EXISTS takes_attendance BOOLEAN DEFAULT NULL');
        $this->addSql('ALTER TABLE review ADD COLUMN IF NOT EXISTS attendance_frequency VARCHAR(50) DEFAULT NULL');
        $this->addSql('ALTER TABLE review ADD COLUMN IF NOT EXISTS penalizes_spelling BOOLEAN DEFAULT NULL');
        $this->addSql('ALTER TABLE review ADD COLUMN IF NOT EXISTS allows_late_submissions BOOLEAN DEFAULT NULL');
        $this->addSql('ALTER TABLE review ADD COLUMN IF NOT EXISTS requires_tutoring_sessions BOOLEAN DEFAULT NULL');
        $this->addSql('ALTER TABLE review ADD COLUMN IF NOT EXISTS has_recorded_classes_or_online_material BOOLEAN DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        // Restaurar columnas antiguas
        $this->addSql('ALTER TABLE review ADD COLUMN IF NOT EXISTS score_ease INT NOT NULL DEFAULT 5');
        $this->addSql('ALTER TABLE review ADD COLUMN IF NOT EXISTS score_learning INT NOT NULL DEFAULT 5');
        $this->addSql("ALTER TABLE review ADD COLUMN IF NOT EXISTS description TEXT NOT NULL DEFAULT ''");
        $this->addSql("ALTER TABLE review ADD COLUMN IF NOT EXISTS tips TEXT NOT NULL DEFAULT ''");
        $this->addSql('ALTER TABLE review ADD COLUMN IF NOT EXISTS academic_year INT NOT NULL DEFAULT 2024');

        // Eliminar nuevas columnas
        $this->addSql('ALTER TABLE review DROP COLUMN IF EXISTS score_difficulty');
        $this->addSql('ALTER TABLE review DROP COLUMN IF EXISTS score_workload');
        $this->addSql('ALTER TABLE review DROP COLUMN IF EXISTS score_exam_difficulty');
        $this->addSql('ALTER TABLE review DROP COLUMN IF EXISTS attendance_mandatory');
        $this->addSql('ALTER TABLE review DROP COLUMN IF EXISTS attendance_counts_for_grade');
        $this->addSql('ALTER TABLE review DROP COLUMN IF EXISTS many_assignments');
        $this->addSql('ALTER TABLE review DROP COLUMN IF EXISTS assignments_weight_more_than_exam');
        $this->addSql('ALTER TABLE review DROP COLUMN IF EXISTS allows_notes_in_exam');
        $this->addSql('ALTER TABLE review DROP COLUMN IF EXISTS participation_boosts_grade');
        $this->addSql('ALTER TABLE review DROP COLUMN IF EXISTS explains_well');
        $this->addSql('ALTER TABLE review DROP COLUMN IF EXISTS accessible');
        $this->addSql('ALTER TABLE review DROP COLUMN IF EXISTS exam_is_test');
        $this->addSql('ALTER TABLE review DROP COLUMN IF EXISTS gives_second_chances');
        $this->addSql('ALTER TABLE review DROP COLUMN IF EXISTS follows_fixed_syllabus');
        $this->addSql('ALTER TABLE review DROP COLUMN IF EXISTS grades_quickly');
        $this->addSql('ALTER TABLE review DROP COLUMN IF EXISTS repeats_old_exams');
        $this->addSql('ALTER TABLE review DROP COLUMN IF EXISTS wrong_answer_penalty');
        $this->addSql('ALTER TABLE review DROP COLUMN IF EXISTS wrong_answer_penalty_amount');
        $this->addSql('ALTER TABLE review DROP COLUMN IF EXISTS reuses_old_questions');
        $this->addSql('ALTER TABLE review DROP COLUMN IF EXISTS gives_closed_syllabus');
        $this->addSql('ALTER TABLE review DROP COLUMN IF EXISTS unexpected_exams');
        $this->addSql('ALTER TABLE review DROP COLUMN IF EXISTS shares_sample_exams');
        $this->addSql('ALTER TABLE review DROP COLUMN IF EXISTS allows_calculator_formula_sheet');
        $this->addSql('ALTER TABLE review DROP COLUMN IF EXISTS rounds_up_final_grade');
        $this->addSql('ALTER TABLE review DROP COLUMN IF EXISTS has_partial_exams');
        $this->addSql('ALTER TABLE review DROP COLUMN IF EXISTS saves_partial_grades');
        $this->addSql('ALTER TABLE review DROP COLUMN IF EXISTS assignments_boost_grade_a_lot');
        $this->addSql('ALTER TABLE review DROP COLUMN IF EXISTS has_final_exam');
        $this->addSql('ALTER TABLE review DROP COLUMN IF EXISTS can_pass_without_attending');
        $this->addSql('ALTER TABLE review DROP COLUMN IF EXISTS extra_points');
        $this->addSql('ALTER TABLE review DROP COLUMN IF EXISTS averages_even_if_fail');
        $this->addSql('ALTER TABLE review DROP COLUMN IF EXISTS reputation_hard');
        $this->addSql('ALTER TABLE review DROP COLUMN IF EXISTS takes_attendance');
        $this->addSql('ALTER TABLE review DROP COLUMN IF EXISTS attendance_frequency');
        $this->addSql('ALTER TABLE review DROP COLUMN IF EXISTS penalizes_spelling');
        $this->addSql('ALTER TABLE review DROP COLUMN IF EXISTS allows_late_submissions');
        $this->addSql('ALTER TABLE review DROP COLUMN IF EXISTS requires_tutoring_sessions');
        $this->addSql('ALTER TABLE review DROP COLUMN IF EXISTS has_recorded_classes_or_online_material');
    }
}
