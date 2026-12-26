<?php

namespace App\Service;

use App\ApiResource\PublicReviewOutput;
use App\ApiResource\ReviewOutput;
use App\Entity\Review;
use App\Entity\User;
use App\Repository\ReviewLikeRepository;
use App\Repository\ReviewRepository;
use App\Repository\ReviewTagRepository;
use Symfony\Component\Uid\Uuid;

/** Convierte reseñas en lo que ve cada lector, con las consultas en lote. */
final class ReviewOutputMapper
{
    public function __construct(
        private readonly ReviewRepository $reviews,
        private readonly ReviewTagRepository $tags,
        private readonly ReviewLikeRepository $likes,
        private readonly ReportFlag $reportFlag,
    ) {
    }

    /** Para su autor. */
    public function map(Review $review): ReviewOutput
    {
        return $this->mapMany([$review])[0];
    }

    /** Para un administrador. */
    public function mapWithAuthor(Review $review): ReviewOutput
    {
        return $this->mapManyWithAuthor([$review])[0];
    }

    /**
     * @param list<Review> $reviews
     *
     * @return list<ReviewOutput>
     */
    public function mapMany(array $reviews): array
    {
        $tags = $this->tagsOf($reviews);

        return array_map(static function (Review $review) use ($tags): ReviewOutput {
            $professor = $review->getProfessorSubject()->getProfessor();

            $o = new ReviewOutput();
            $o->id = (string) $review->getId();
            $o->professor = ['id' => (string) $professor->getId(), 'fullName' => $professor->getFullName()];
            $o->status = $review->getStatus()->value;
            $o->availability = $review->getProfessorSubject()->getAvailability();
            $o->updatedAt = $review->getUpdatedAt()->format('Y-m-d');
            self::fill($o, $review, $tags);

            return $o;
        }, $reviews);
    }

    /**
     * @param list<Review> $reviews
     *
     * @return list<ReviewOutput>
     */
    public function mapManyWithAuthor(array $reviews): array
    {
        $counts = $this->reviews->countByAuthors(array_map(static fn (Review $r): User => $r->getUser(), $reviews));

        $outputs = $this->mapMany($reviews);
        foreach ($reviews as $i => $review) {
            $author = $review->getUser();
            $id = (string) $author->getId();
            $outputs[$i]->author = ['id' => $id, 'reviewCount' => $counts[$id] ?? 0, 'isBanned' => $author->isBanned()];
        }

        return $outputs;
    }

    /**
     * Para cualquiera. Quien llama ya ha comprobado que son públicas.
     *
     * @param list<Review> $reviews
     *
     * @return list<PublicReviewOutput>
     */
    public function mapManyPublic(array $reviews, ?User $reader): array
    {
        $ids = array_map(static fn (Review $r): string => (string) $r->getId(), $reviews);
        $tags = $this->tagsOf($reviews);
        $likes = $this->likes->countsByReviewIds($ids);
        $liked = null !== $reader ? $this->likes->likedByUserForReviews($ids, $reader) : [];
        $reported = [] === $ids ? [] : array_flip($this->reportFlag->reportedIds('review', $ids));

        return array_map(static function (Review $review) use ($tags, $likes, $liked, $reported, $reader): PublicReviewOutput {
            $id = (string) $review->getId();

            $o = new PublicReviewOutput();
            $o->likeCount = $likes[$id] ?? 0;
            $o->reported = isset($reported[$id]);
            if (null !== $reader) {
                $o->likedByMe = $liked[$id] ?? false;
                $o->mine = $review->getUser()->getId()->equals($reader->getId());
            }
            self::fill($o, $review, $tags);

            return $o;
        }, $reviews);
    }

    /**
     * @param list<Review> $reviews
     *
     * @return array<string, list<array{id: string, name: string}>>
     */
    private function tagsOf(array $reviews): array
    {
        return $this->tags->findByReviewIds(array_map(static fn (Review $r): Uuid => $r->getId(), $reviews));
    }

    /**
     * @param array<string, list<array{id: string, name: string}>> $tags
     */
    private static function fill(PublicReviewOutput|ReviewOutput $o, Review $review, array $tags): void
    {
        $professorSubject = $review->getProfessorSubject();
        $subject = $professorSubject->getSubject();

        $o->publicId = (string) $review->getPublicId();
        $o->professorSubject = '/api/professor_subjects/'.$professorSubject->getId();
        $o->subject = ['id' => (string) $subject->getId(), 'name' => $subject->getName()];
        $o->scoreGlobal = $review->getScoreGlobal();
        $o->scoreDifficulty = $review->getScoreDifficulty();
        $o->scoreWorkload = $review->getScoreWorkload();
        $o->academicYear = $review->getAcademicYear();
        $o->attendance = $review->getAttendance()?->value;
        $o->examIsTest = $review->getExamIsTest();
        $o->wrongAnswerPenalty = $review->getWrongAnswerPenalty();
        $o->hasPartialExams = $review->getHasPartialExams();
        $o->allowsMaterialInExam = $review->getAllowsMaterialInExam();
        $o->sharesSampleExams = $review->getSharesSampleExams();
        $o->examMatchesClass = $review->getExamMatchesClass();
        $o->explainsWell = $review->getExplainsWell();
        $o->accessible = $review->getAccessible();
        $o->gradesQuickly = $review->getGradesQuickly();
        $o->hasRecordedClassesOrOnlineMaterial = $review->getHasRecordedClassesOrOnlineMaterial();
        $o->tags = $tags[(string) $review->getId()] ?? [];
    }
}
