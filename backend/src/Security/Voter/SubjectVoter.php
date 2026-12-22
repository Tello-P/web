<?php

namespace App\Security\Voter;

use App\Entity\Subject;
use App\Entity\User;
use App\Enum\CatalogStatus;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Flujo de edición propio de Subject (Sprint 4, extra): mismo esquema que
 * DegreeVoter.
 *
 * @extends Voter<'EDIT', Subject>
 */
final class SubjectVoter extends Voter
{
    public const EDIT = 'EDIT';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::EDIT === $attribute && $subject instanceof Subject;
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

        return $subject->getCreatedBy() === $user && CatalogStatus::Pending === $subject->getStatus();
    }
}
