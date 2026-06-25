<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Professor;
use App\Enum\ProfessorStatus;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * POST /professors: el profesor nace Published (visible de inmediato).
 * Si quien lo crea es ROLE_USER (no admin), se marca needsReview=true para
 * que aparezca en la cola de moderación del admin sin bloquear la visibilidad.
 * Si lo crea el propio admin, needsReview=false y no genera trabajo de revisión.
 *
 * @implements ProcessorInterface<Professor, Professor>
 */
final class ProfessorProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly Security $security,
    ) {}

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Professor
    {
        $data->setStatus(ProfessorStatus::Published);
        $data->setNeedsReview(!$this->security->isGranted('ROLE_ADMIN'));

        $this->entityManager->persist($data);
        $this->entityManager->flush();

        return $data;
    }
}
