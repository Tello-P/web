<?php

namespace App\Security\Voter;

use App\Entity\ReviewComment;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Mismo esquema que ReviewVoter (Sprint 3, I3.4): ADMIN puede todo, el resto
 * solo sobre sus propios comentarios.
 *
 * @extends Voter<'EDIT'|'DELETE', ReviewComment>
 */
final class ReviewCommentVoter extends Voter
{
    public const EDIT = 'EDIT';
    public const DELETE = 'DELETE';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return in_array($attribute, [self::EDIT, self::DELETE], true) && $subject instanceof ReviewComment;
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

        return $subject->getUser() === $user;
    }
}
