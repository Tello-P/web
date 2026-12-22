<?php

namespace App\ApiResource;

use Symfony\Component\Validator\Constraints as Assert;

/** Texto de la réplica de un docente, ya acordado con él. Lo publica un administrador. */
final class ProfessorReplyInput
{
    #[Assert\NotBlank(message: 'Escribe el texto de la réplica.', normalizer: 'trim')]
    #[Assert\Length(max: 1000, normalizer: 'trim', maxMessage: 'La réplica no puede pasar de {{ limit }} caracteres.')]
    #[Assert\Regex(pattern: '~<[a-z!/?]~i', match: false, message: 'La réplica es texto plano: quita las etiquetas HTML.')]
    #[Assert\Regex(pattern: '~[^\P{C}\r\n\t]~u', match: false, message: 'La réplica contiene caracteres no válidos.')]
    public string $text = '';
}
