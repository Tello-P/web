<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\ProfessorReplyOutput;
use App\Repository\ProfessorSubjectRepository;
use Symfony\Component\Uid\Uuid;

/**
 * GET /admin/professor_subjects/{id}/reply: la réplica aunque la ficha o el
 * vínculo no sean públicos, que es cuando el resumen no la enseña.
 *
 * @implements ProviderInterface<ProfessorReplyOutput>
 */
final class ProfessorReplyProvider implements ProviderInterface
{
    public function __construct(private readonly ProfessorSubjectRepository $professorSubjects)
    {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ?ProfessorReplyOutput
    {
        $id = $uriVariables['id'] ?? null;
        $uuid = $id instanceof Uuid ? $id : (\is_string($id) && Uuid::isValid($id) ? Uuid::fromString($id) : null);
        $professorSubject = null !== $uuid ? $this->professorSubjects->find($uuid) : null;

        // Sin réplica, un 200 vacío: que un docente no haya contestado no es un
        // error, y el 404 queda para un vínculo que no existe.
        return null !== $professorSubject ? ProfessorReplyOutput::of($professorSubject) ?? new ProfessorReplyOutput() : null;
    }
}
