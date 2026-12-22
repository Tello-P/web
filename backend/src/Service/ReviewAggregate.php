<?php

namespace App\Service;

use App\Entity\Review;
use App\Enum\ReviewStatus;

/**
 * Único sitio donde se decide si una Review cuenta para el agregado de su
 * ProfessorSubject, y el único que llama a add/removeReviewScore.
 *
 * Antes la condición estaba copiada en cada processor de escritura y no
 * decía lo mismo en todos: ReviewDeleteProcessor, ReviewModerationProcessor
 * y ReportResolutionProcessor solo miraban el status, mientras que
 * DataRequestResolutionProcessor sí comprobaba también excludedFromAggregate.
 * El resultado era un doble decremento real: al banear a un usuario sus
 * reseñas se restan del agregado y quedan marcadas como excluidas, pero
 * siguen en estado Published — así que si un admin ocultaba o borraba
 * después una de ellas, se volvía a restar. La nota media pública de un
 * profesor podía quedarse por debajo de cero, y el desbaneo la desviaba más.
 *
 * La invariante, en un solo lugar: una Review cuenta si y solo si está
 * Published, no borrada y no excluida por un baneo. En DQL está en
 * ReviewRepository::counting().
 */
final class ReviewAggregate
{
    /** La misma condición que counts(), para SQL directo sobre "review r". */
    public const string COUNTS_SQL = "r.deleted_at IS NULL AND r.status = 'published' AND r.excluded_from_aggregate = false";

    public function counts(Review $review): bool
    {
        return ReviewStatus::Published === $review->getStatus()
            && null === $review->getDeletedAt()
            && !$review->isExcludedFromAggregate();
    }

    /**
     * Resta la reseña del agregado si estaba contando. Idempotente frente a
     * un segundo intento: quien llama ya ha cambiado (o va a cambiar) el
     * estado que hace que deje de contar.
     */
    public function removeIfCounted(Review $review): void
    {
        if (!$this->counts($review)) {
            return;
        }

        $review->getProfessorSubject()->removeReviewScore($review->getScoreGlobal());
    }

    /**
     * Vuelve a sumar la reseña al agregado, salvo que siga sin contar por
     * otro motivo: desbanear a un usuario no debe resucitar en la media una
     * reseña que un admin ocultó mientras tanto, ni una que su autor borró.
     */
    public function addIfCounts(Review $review): void
    {
        if (!$this->counts($review)) {
            return;
        }

        $review->getProfessorSubject()->addReviewScore($review->getScoreGlobal());
    }

    /**
     * Ajusta la suma al editar la nota. Si la reseña no cuenta (oculta por
     * moderación, por ejemplo) no se toca nada: al restaurarla, addIfCounts
     * sumará la nota vigente en ese momento.
     */
    public function applyDeltaIfCounts(Review $review, int $delta): void
    {
        if (!$this->counts($review)) {
            return;
        }

        $review->getProfessorSubject()->applyReviewScoreDelta($delta);
    }
}
