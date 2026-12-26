<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\MyProposal;
use App\Entity\User;
use App\Enum\CatalogStatus;
use App\Enum\ProfessorStatus;
use App\Repository\DegreeRepository;
use App\Repository\ProfessorRepository;
use App\Repository\ProfessorSubjectRepository;
use App\Repository\SubjectRepository;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * @implements ProviderInterface<MyProposal>
 */
final class MyProposalsProvider implements ProviderInterface
{
    public function __construct(
        private readonly Security $security,
        private readonly ProfessorRepository $professors,
        private readonly DegreeRepository $degrees,
        private readonly SubjectRepository $subjects,
        private readonly ProfessorSubjectRepository $professorSubjects,
    ) {
    }

    /**
     * @return list<MyProposal>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $user = $this->security->getUser();

        return $user instanceof User ? $this->of($user) : [];
    }

    /**
     * @return list<MyProposal>
     */
    public function of(User $user): array
    {
        $pending = ['createdBy' => $user, 'status' => CatalogStatus::Pending];
        $order = ['id' => 'ASC'];
        $proposals = [];

        foreach ($this->professors->findBy(['createdBy' => $user, 'status' => ProfessorStatus::Pending], $order) as $professor) {
            $proposals[] = new MyProposal('professor', (string) $professor->getId(), $professor->getFullName(), '');
        }
        foreach ($this->degrees->findBy($pending, $order) as $degree) {
            $proposals[] = new MyProposal('degree', (string) $degree->getId(), $degree->getName(), $degree->getUniversity()->getName());
        }
        foreach ($this->subjects->findBy($pending, $order) as $subject) {
            $proposals[] = new MyProposal('subject', (string) $subject->getId(), $subject->getName(), $subject->getDegree()->getName());
        }
        foreach ($this->professorSubjects->findBy($pending, $order) as $link) {
            $proposals[] = new MyProposal('professor_subject', (string) $link->getId(), $link->getProfessor()->getFullName(), $link->getSubject()->getName());
        }

        return $proposals;
    }
}
