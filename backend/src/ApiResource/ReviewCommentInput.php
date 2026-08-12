<?php

namespace App\ApiResource;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Contrato de entrada de ReviewComment, solo para Post (Sprint 3, I3.4): la
 * Put usa la propia entidad como input (ver ReviewComment::$review/$user,
 * ApiProperty(writable: false), para que no se pueda mover un comentario a
 * otra reseña ni cambiar su autor editándolo).
 *
 * $review es la IRI en bruto (string), no App\Entity\Review: el Get de
 * Review usa un output DTO (ReviewOutput) vía ReviewOutputProvider, y el
 * IriConverter resuelve cualquier IRI despachando al provider de la
 * operación — para Review eso devuelve un ReviewOutput, no la entidad, así
 * que la resolución automática de IRI a objeto (la que sí funciona para
 * ProfessorSubject en ReviewInput, cuyo Get no tiene output propio) falla
 * aquí con "Invalid IRI". ReviewCommentProcessor extrae el id a mano, igual
 * que ReviewProcessor hace con uriVariables['id'].
 */
final class ReviewCommentInput
{
    #[Assert\NotBlank]
    public string $review = '';

    // El tope vive también aquí, no solo en la entidad: Post y Put usan este
    // DTO como input, así que es este objeto —y no ReviewComment— el que pasa
    // por el validador de API Platform.
    #[Assert\NotBlank]
    #[Assert\Length(max: 1000, maxMessage: 'Un comentario no puede pasar de {{ limit }} caracteres.')]
    public string $content = '';
}
