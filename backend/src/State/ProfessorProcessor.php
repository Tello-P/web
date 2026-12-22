<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Professor;
use App\Entity\User;
use App\Enum\ProfessorStatus;
use App\Repository\ProfessorRepository;
use App\Service\SuppressedNames;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Uid\Uuid;

/**
 * POST y PUT /professors. El PUT, solo de admin, corrige el nombre y nada más.
 *
 * Un profesor creado por ROLE_USER nace Pending: queda
 * fuera del listado público (ProfessorVisibilityExtension) hasta que un
 * admin lo apruebe desde la cola de moderación.
 *
 * Publicar de inmediato y revisar después —como se hacía antes— convertía la
 * moderación en un trámite retroactivo: cualquiera con una cuenta podía
 * publicar el nombre de una persona real, ya identificable y ya asociado a
 * puntuaciones, y la revisión solo servía para retirarlo cuando el daño
 * estaba hecho.
 *
 * Si lo crea un admin nace Published y sin trabajo de revisión pendiente.
 *
 * @implements ProcessorInterface<Professor, Professor>
 */
final class ProfessorProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ProfessorRepository $professors,
        private readonly Security $security,
        private readonly SuppressedNames $suppressedNames,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Professor
    {
        $id = $uriVariables['id'] ?? null;
        if (null !== $id) {
            return $this->rename($id, $data);
        }

        $isAdmin = $this->security->isGranted('ROLE_ADMIN');
        $user = $this->security->getUser();
        \assert($user instanceof User);

        // La ficha aún no tiene universidad: se prueba con la de quien la
        // propone. Con otra, salta al vincular la asignatura.
        if ($this->suppressedNames->isBlocked($data->getFullName(), $user->getUniversity())) {
            throw new ConflictHttpException('No se puede añadir esta ficha. Puede que ya exista o que se esté revisando.');
        }

        $data->setCreatedBy($user);

        $data->setStatus($isAdmin ? ProfessorStatus::Published : ProfessorStatus::Pending);
        $data->setNeedsReview(!$isAdmin);

        $this->entityManager->persist($data);
        $this->entityManager->flush();

        return $data;
    }

    private function rename(string|Uuid $id, Professor $input): Professor
    {
        $professor = $this->professors->find($id instanceof Uuid ? $id : Uuid::fromString($id));
        if (null === $professor) {
            throw new NotFoundHttpException();
        }

        $professor->setFullName($input->getFullName());
        $this->entityManager->flush();

        return $professor;
    }
}
