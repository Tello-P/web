<?php

namespace App\Security\Voter;

use App\Entity\Degree;
use App\Entity\User;
use App\Enum\CatalogStatus;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Flujo de edición propio de Degree (Sprint 4, extra): ROLE_ADMIN puede
 * todo; el resto solo sobre el Degree que él mismo creó y mientras siga
 * pendiente: editar lo ya aprobado publicaría un texto que nadie ha revisado.
 *
 * @extends Voter<'EDIT', Degree>
 */
final class DegreeVoter extends Voter
{
    public const EDIT = 'EDIT';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::EDIT === $attribute && $subject instanceof Degree;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return false;
        }

        if (in_array('ROLE_ADMIN', $user->getRoles(), true)) {
            return true;
        }

        // createdBy es nullable (filas previas a esta migración): la
        // comparación da false de forma natural si es null, sin rama
        // especial — solo ROLE_ADMIN puede editar esas.
        return $subject->getCreatedBy() === $user && CatalogStatus::Pending === $subject->getStatus();
    }
}
