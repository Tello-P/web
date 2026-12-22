<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Subject;
use App\Entity\User;
use App\Enum\CatalogStatus;
use App\Repository\SubjectRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Uid\Uuid;

/**
 * Post y Put de Subject (Sprint 4, extra): mismo razonamiento que
 * DegreeProcessor. El Put solo toca name/year (year tiene default 1 en la
 * entidad, leerlo en el objeto deserializado nunca revienta); degree nunca
 * se toca, por la misma razón que university en Degree.
 *
 * @implements ProcessorInterface<Subject, Subject>
 */
final class SubjectProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly SubjectRepository $subjects,
        private readonly Security $security,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Subject
    {
        $id = $uriVariables['id'] ?? null;
        if (null !== $id) {
            return $this->update($id, $data);
        }

        return $this->create($data);
    }

    private function create(Subject $data): Subject
    {
        $user = $this->security->getUser();
        \assert($user instanceof User);

        // Mismo mensaje que con un docente: no dice si existe o si está en revisión.
        if ($this->subjects->nameExists($data->getName(), $data->getDegree())) {
            throw new ConflictHttpException('No se puede añadir. Puede que ya exista o que se esté revisando.');
        }

        $data->setCreatedBy($user)
            ->setStatus($this->security->isGranted('ROLE_ADMIN') ? CatalogStatus::Published : CatalogStatus::Pending);

        $this->entityManager->persist($data);
        $this->entityManager->flush();

        return $data;
    }

    private function update(string|Uuid $id, Subject $input): Subject
    {
        $uuid = $id instanceof Uuid ? $id : (Uuid::isValid($id) ? Uuid::fromString($id) : null);
        $subject = null !== $uuid ? $this->subjects->find($uuid) : null;

        if (null === $subject) {
            throw new NotFoundHttpException();
        }

        $subject->setName($input->getName())->setYear($input->getYear());
        $this->entityManager->flush();

        return $subject;
    }
}
