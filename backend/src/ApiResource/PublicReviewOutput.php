<?php

namespace App\ApiResource;

use Symfony\Component\Serializer\Attribute\Groups;

/**
 * Una reseña tal como la ve cualquiera. Lo que no puede estar aquí: autor,
 * alias, id interno (UUID v7, contiene la hora de creación) ni ninguna fecha.
 * Las preguntas sin contestar no salen.
 */
final class PublicReviewOutput
{
    /** UUID v4, el único identificador público de la reseña. */
    #[Groups(['review:public'])]
    public string $publicId = '';

    /** IRI. */
    #[Groups(['review:public'])]
    public string $professorSubject = '';

    /** @var array{id: string, name: string} */
    #[Groups(['review:public'])]
    public array $subject = ['id' => '', 'name' => ''];

    #[Groups(['review:public'])]
    public int $scoreGlobal = 0;

    #[Groups(['review:public'])]
    public int $scoreDifficulty = 0;

    #[Groups(['review:public'])]
    public int $scoreWorkload = 0;

    #[Groups(['review:public'])]
    public int $academicYear = 0;

    #[Groups(['review:public'])]
    public ?string $attendance = null;

    #[Groups(['review:public'])]
    public ?bool $examIsTest = null;

    #[Groups(['review:public'])]
    public ?bool $wrongAnswerPenalty = null;

    #[Groups(['review:public'])]
    public ?bool $hasPartialExams = null;

    #[Groups(['review:public'])]
    public ?bool $allowsMaterialInExam = null;

    #[Groups(['review:public'])]
    public ?bool $sharesSampleExams = null;

    #[Groups(['review:public'])]
    public ?bool $examMatchesClass = null;

    #[Groups(['review:public'])]
    public ?bool $explainsWell = null;

    #[Groups(['review:public'])]
    public ?bool $accessible = null;

    #[Groups(['review:public'])]
    public ?bool $gradesQuickly = null;

    #[Groups(['review:public'])]
    public ?bool $hasRecordedClassesOrOnlineMaterial = null;

    /**
     * Incluye las retiradas que la reseña ya llevaba.
     *
     * @var list<array{id: string, name: string}>
     */
    #[Groups(['review:public'])]
    public array $tags = [];

    #[Groups(['review:public'])]
    public int $likeCount = 0;

    /** Aviso automático: hay una denuncia pendiente (ver ReportFlag). */
    #[Groups(['review:public'])]
    public bool $reported = false;

    /** Solo con sesión. */
    #[Groups(['review:public'])]
    public ?bool $likedByMe = null;

    /** Si es del propio usuario. Solo con sesión. */
    #[Groups(['review:public'])]
    public ?bool $mine = null;
}
