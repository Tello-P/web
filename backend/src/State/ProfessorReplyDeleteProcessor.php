<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\ProfessorSubject;
use Doctrine\ORM\EntityManagerInterface;

/**
 * DELETE /admin/professor_subjects/{id}/reply: quita la réplica, no la pareja.
 *
 * @implements ProcessorInterface<ProfessorSubject, null>
 */
final class ProfessorReplyDeleteProcessor implements ProcessorInterface
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): null
    {
        $data->clearReply();
        $this->entityManager->flush();

        return null;
    }
}
