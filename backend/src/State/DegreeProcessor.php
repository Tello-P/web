<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Degree;
use App\Entity\User;
use App\Enum\CatalogStatus;
use App\Repository\DegreeRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Uid\Uuid;

/**
 * Post y Put de Degree (Sprint 4, extra). Post fija createdBy desde el
 * token antes de persistir.
 *
 * Put usa este mismo processor en vez del PersistProcessor por defecto: un
 * body que solo envía {"name": "..."} (sin university) hace que
 * PersistProcessor reviente leyendo por reflexión la propiedad no-nullable
 * sin default $university sobre el objeto deserializado. Aquí
 * solo se toca $data->getName(), nunca university/createdBy.
 *
 * @implements ProcessorInterface<Degree, Degree>
 */
final class DegreeProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly DegreeRepository $degrees,
        private readonly Security $security,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Degree
    {
        $id = $uriVariables['id'] ?? null;
        if (null !== $id) {
            return $this->update($id, $data);
        }

        return $this->create($data);
    }

    private function create(Degree $data): Degree
    {
        $user = $this->security->getUser();
        \assert($user instanceof User);

        // Mismo mensaje que con un docente: no dice si existe o si está en revisión.
        if ($this->degrees->nameExists($data->getName(), $data->getUniversity())) {
            throw new ConflictHttpException('No se puede añadir. Puede que ya exista o que se esté revisando.');
        }

        $data->setCreatedBy($user)
            ->setStatus($this->security->isGranted('ROLE_ADMIN') ? CatalogStatus::Published : CatalogStatus::Pending);

        $this->entityManager->persist($data);
        $this->entityManager->flush();

        return $data;
    }

    private function update(string|Uuid $id, Degree $input): Degree
    {
        $uuid = $id instanceof Uuid ? $id : (Uuid::isValid($id) ? Uuid::fromString($id) : null);
        $degree = null !== $uuid ? $this->degrees->find($uuid) : null;

        if (null === $degree) {
            throw new NotFoundHttpException();
        }

        $degree->setName($input->getName());
        $this->entityManager->flush();

        return $degree;
    }
}
