<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\ProfessorReplyInput;
use App\ApiResource\ProfessorReplyOutput;
use App\Entity\User;
use App\Repository\ProfessorSubjectRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * PUT /admin/professor_subjects/{id}/reply: publica o sustituye la réplica del
 * docente. Se guarda qué administrador y cuándo.
 *
 * @implements ProcessorInterface<ProfessorReplyInput, ProfessorReplyOutput>
 */
final class ProfessorReplyProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ProfessorSubjectRepository $professorSubjects,
        private readonly Security $security,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ProfessorReplyOutput
    {
        $professorSubject = $this->professorSubjects->find($uriVariables['id']) ?? throw new NotFoundHttpException();

        $admin = $this->security->getUser();
        \assert($admin instanceof User);

        $professorSubject->publishReply(str_replace("\r\n", "\n", trim($data->text)), $admin);
        $this->entityManager->flush();

        $output = ProfessorReplyOutput::of($professorSubject);
        \assert(null !== $output);

        return $output;
    }
}
