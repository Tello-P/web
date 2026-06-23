<?php

namespace App\ApiResource;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Entrada de POST /users/{id}/ban (Sprint 5, I5.1) — mismo patrón que
 * ReviewModerationInput/ProfessorModerationInput: solo `action`.
 */
final class UserBanInput
{
    #[Assert\Choice(choices: ['ban', 'unban'])]
    public string $action = '';
}
