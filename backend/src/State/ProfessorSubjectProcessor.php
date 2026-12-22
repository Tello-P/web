<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\ProfessorSubject;
use App\Entity\User;
use App\Enum\CatalogStatus;
use App\Service\SuppressedNames;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * POST /professor_subjects. El 409 es el mismo si la asociación existe, si está
 * pendiente, si se rechazó o si el docente pidió su supresión: distinguirlos
 * contaría a cualquiera lo que no es público.
 *
 * @implements ProcessorInterface<ProfessorSubject, ProfessorSubject>
 */
final class ProfessorSubjectProcessor implements ProcessorInterface
{
    public const CONFLICT = 'No se puede añadir esta asignación. Puede que ya exista o que se esté revisando.';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly SuppressedNames $suppressedNames,
        private readonly Security $security,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ProfessorSubject
    {
        $user = $this->security->getUser();
        \assert($user instanceof User);

        // El docente no tiene universidad propia: aquí es donde se conoce.
        if ($this->suppressedNames->isBlocked($data->getProfessor()->getFullName(), $data->getSubject()->getDegree()->getUniversity())) {
            throw new ConflictHttpException(self::CONFLICT);
        }

        $data->setCreatedBy($user)
            ->setStatus($this->security->isGranted('ROLE_ADMIN') ? CatalogStatus::Published : CatalogStatus::Pending);

        $this->entityManager->persist($data);

        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException) {
            throw new ConflictHttpException(self::CONFLICT);
        }

        return $data;
    }
}
