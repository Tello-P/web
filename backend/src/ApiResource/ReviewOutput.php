<?php

namespace App\ApiResource;

use Symfony\Component\Serializer\Attribute\Groups;

/**
 * Una reseña tal como la ven su autor y los administradores. Para el público,
 * PublicReviewOutput.
 */
final class ReviewOutput
{
    /** Id interno: el que usan PUT, DELETE y la moderación. */
    #[Groups(['review:read'])]
    public string $id = '';

    /** El que sale en público, para reconocerla en la ficha o en una denuncia. */
    #[Groups(['review:read'])]
    public string $publicId = '';

    /** IRI. */
    #[Groups(['review:read'])]
    public string $professorSubject = '';

    /** @var array{id: string, fullName: string} */
    #[Groups(['review:read'])]
    public array $professor = ['id' => '', 'fullName' => ''];

    /** @var array{id: string, name: string} */
    #[Groups(['review:read'])]
    public array $subject = ['id' => '', 'name' => ''];

    #[Groups(['review:read'])]
    public string $status = '';

    /** Ver ProfessorSubject::getAvailability(). */
    #[Groups(['review:read'])]
    public string $availability = '';

    /** A día (Y-m-d). */
    #[Groups(['review:read'])]
    public string $updatedAt = '';

    #[Groups(['review:read'])]
    public int $scoreGlobal = 0;

    #[Groups(['review:read'])]
    public int $scoreDifficulty = 0;

    #[Groups(['review:read'])]
    public int $scoreWorkload = 0;

    #[Groups(['review:read'])]
    public int $academicYear = 0;

    #[Groups(['review:read'])]
    public ?string $attendance = null;

    #[Groups(['review:read'])]
    public ?bool $examIsTest = null;

    #[Groups(['review:read'])]
    public ?bool $wrongAnswerPenalty = null;

    #[Groups(['review:read'])]
    public ?bool $hasPartialExams = null;

    #[Groups(['review:read'])]
    public ?bool $allowsMaterialInExam = null;

    #[Groups(['review:read'])]
    public ?bool $sharesSampleExams = null;

    #[Groups(['review:read'])]
    public ?bool $examMatchesClass = null;

    #[Groups(['review:read'])]
    public ?bool $explainsWell = null;

    #[Groups(['review:read'])]
    public ?bool $accessible = null;

    #[Groups(['review:read'])]
    public ?bool $gradesQuickly = null;

    #[Groups(['review:read'])]
    public ?bool $hasRecordedClassesOrOnlineMaterial = null;

    /**
     * Incluye las retiradas que la reseña ya llevaba.
     *
     * @var list<array{id: string, name: string}>
     */
    #[Groups(['review:read'])]
    public array $tags = [];

    /**
     * Solo para administradores. Nunca el correo.
     *
     * @var array{id: string, reviewCount: int, isBanned: bool}|null
     */
    #[Groups(['review:admin'])]
    public ?array $author = null;
}
