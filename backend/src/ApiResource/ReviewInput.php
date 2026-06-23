<?php

namespace App\ApiResource;

use App\Entity\ProfessorSubject;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Contrato de entrada de Review (Sprint 3, I3.2). Deliberadamente NO incluye
 * status, updatedAt ni deletedAt: no existe ninguna vía para que un cliente
 * los fije. updatedAt escribible sería una forma directa de saltarse el
 * cooldown de 30 días (backdatear y forzar el camino "found, >= 30 días");
 * status escribible permitiría nacer en Hidden, saltándose la moderación de
 * Sprint 4.
 */
final class ReviewInput
{
    /**
     * Tipado a la entidad (no string) para que el denormalizador de API
     * Platform resuelva la IRI a una ProfessorSubject gestionada
     * automáticamente, igual que professor/subject en ProfessorSubject.
     */
    #[Assert\NotNull]
    public ?ProfessorSubject $professorSubject = null;

    #[Assert\Range(min: 1, max: 10)]
    public int $scoreGlobal = 0;

    #[Assert\Range(min: 1, max: 10)]
    public int $scoreEase = 0;

    #[Assert\Range(min: 1, max: 10)]
    public int $scoreLearning = 0;

    public string $description = '';

    public string $tips = '';

    public int $academicYear = 0;

    /**
     * IDs (no IRIs) de App\Entity\ReviewTag (Sprint 5, I5.3). Texto plano de
     * UUIDs, no tipado a la entidad: a diferencia de professorSubject, aquí
     * se necesita poder distinguir "id no existe/desactivado" para dar el
     * 422 correcto en ReviewProcessor antes de tocar agregados — dejar que
     * el denormalizador de IRIs resuelva esto perdería esa distinción.
     *
     * @var list<string>
     */
    public array $tags = [];

    /**
     * No se puede expresar "año actual" con un Assert\Range estático (sus
     * argumentos deben ser constantes de compilación) y un límite superior
     * fijo quedaría obsoleto en silencio. Se calcula en tiempo de petición.
     */
    #[Assert\Callback]
    public function validateAcademicYear(ExecutionContextInterface $context): void
    {
        $maxYear = (int) (new \DateTimeImmutable())->format('Y') + 1;

        if ($this->academicYear < 2000 || $this->academicYear > $maxYear) {
            $context->buildViolation(sprintf('El año académico debe estar entre 2000 y %d.', $maxYear))
                ->atPath('academicYear')
                ->addViolation();
        }
    }
}
