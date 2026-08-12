<?php

namespace App\ApiResource;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Entrada mínima de POST /review_comments/{id}/moderate, con el mismo
 * criterio que ReviewModerationInput: un input propio con solo la acción, en
 * vez de abrir el resto de campos del comentario a la edición del admin.
 */
final class ReviewCommentModerationInput
{
    #[Assert\NotBlank]
    #[Assert\Choice(choices: ['hide', 'restore'], message: 'Acción de moderación desconocida.')]
    public string $action = '';
}
