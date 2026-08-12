<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Professor;
use App\Enum\ProfessorStatus;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * POST /professors. Un profesor creado por ROLE_USER nace Pending: queda
 * fuera del listado público (ProfessorVisibilityExtension) hasta que un
 * admin lo apruebe desde la cola de moderación.
 *
 * Publicar de inmediato y revisar después —como se hacía antes— convertía la
 * moderación en un trámite retroactivo: cualquiera con una cuenta podía
 * publicar el nombre de una persona real, ya identificable y ya asociado a
 * puntuaciones, y la revisión solo servía para retirarlo cuando el daño
 * estaba hecho. Con el registro abierto de par en par (ver sprint anterior)
 * eso era además ilimitado.
 *
 * Si lo crea un admin nace Published y sin trabajo de revisión pendiente.
 *
 * @implements ProcessorInterface<Professor, Professor>
 */
final class ProfessorProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly Security $security,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Professor
    {
        $isAdmin = $this->security->isGranted('ROLE_ADMIN');

        $data->setStatus($isAdmin ? ProfessorStatus::Published : ProfessorStatus::Pending);
        $data->setNeedsReview(!$isAdmin);

        $this->entityManager->persist($data);
        $this->entityManager->flush();

        return $data;
    }
}
