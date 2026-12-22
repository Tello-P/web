<?php

namespace App\State;

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\ReviewOutput;
use App\Entity\Review;
use App\Entity\User;
use App\Repository\ReviewLikeRepository;
use App\Repository\ReviewRepository;
use App\Repository\ReviewTagRepository;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Uid\Uuid;

/**
 * @implements ProviderInterface<ReviewOutput>
 */
final class ReviewOutputProvider implements ProviderInterface
{
    private const DEFAULT_PAGE_SIZE = 30;
    private const MAX_PAGE_SIZE = 100;

    public function __construct(
        private readonly ReviewRepository $reviews,
        private readonly ReviewLikeRepository $likes,
        private readonly ReviewTagRepository $tags,
        private readonly Security $security,
    ) {
    }

    /**
     * @param array<string, mixed> $uriVariables
     * @param array<string, mixed> $context
     *
     * @return ReviewOutput|list<ReviewOutput>|null
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ReviewOutput|array|null
    {
        if ($operation instanceof CollectionOperationInterface) {
            /** @var Request|null $request */
            $request = $context['request'] ?? null;
            $professorId = $request?->query->get('professor');

            if (\is_string($professorId) && Uuid::isValid($professorId)) {
                $reviewEntities = $this->reviews->findAllVisibleByProfessor(Uuid::fromString($professorId));
            } else {
                $reviewEntities = $this->reviews->findAllVisible(...self::pageOf($request));
            }

            return $this->mapMany($reviewEntities);
        }

        $id = $uriVariables['id'] ?? null;
        $uuid = match (true) {
            $id instanceof Uuid => $id,
            \is_string($id) && Uuid::isValid($id) => Uuid::fromString($id),
            default => null,
        };

        if (null === $uuid) {
            return null;
        }

        $review = $this->reviews->findVisibleById($uuid);

        return null !== $review ? $this->mapMany([$review])[0] : null;
    }

    /**
     * Página del listado sin filtro de profesor. No usa el Paginator de API
     * Platform porque esta operación tiene provider propio y devuelve un DTO
     * construido a mano; el tope duro existe para que ningún cliente pueda
     * pedir la base entera con un `itemsPerPage` grande.
     *
     * @return array{int, int} [limit, offset]
     */
    private static function pageOf(?Request $request): array
    {
        $perPage = (int) ($request?->query->get('itemsPerPage') ?? self::DEFAULT_PAGE_SIZE);
        $perPage = max(1, min($perPage, self::MAX_PAGE_SIZE));

        $page = max(1, (int) ($request?->query->get('page') ?? 1));

        return [$perPage, ($page - 1) * $perPage];
    }

    /**
     * Mapea una Review recién escrita para devolverla como respuesta de un
     * write processor (POST/PUT de Review, moderación). Es la misma
     * proyección que usa la lectura —incluidos likeCount y likedByMe— para
     * que el cuerpo de un POST y el de un GET del mismo recurso no puedan
     * divergir.
     */
    public function mapWritten(Review $review): ReviewOutput
    {
        return $this->mapMany([$review])[0];
    }

    /**
     * @param list<Review> $reviewEntities
     *
     * @return list<ReviewOutput>
     */
    private function mapMany(array $reviewEntities): array
    {
        if ([] === $reviewEntities) {
            return [];
        }

        $ids = array_map(static fn (Review $r) => (string) $r->getId(), $reviewEntities);

        $counts = $this->likes->countsByReviewIds($ids);

        $tags = $this->tags->findByReviewIds(array_map(static fn (Review $r) => $r->getId(), $reviewEntities));

        $currentUser = $this->security->getUser();
        $likedByMe = $currentUser instanceof User
            ? $this->likes->likedByUserForReviews($ids, $currentUser)
            : [];

        return array_map(
            fn (Review $r) => $this->mapOne($r, $counts, $likedByMe, $tags),
            $reviewEntities,
        );
    }

    /**
     * @param array<string, int>                                   $counts
     * @param array<string, bool>                                  $likedByMe
     * @param array<string, list<array{id: string, name: string}>> $tags
     */
    private function mapOne(Review $review, array $counts, array $likedByMe, array $tags): ReviewOutput
    {
        $o = new ReviewOutput();
        $rid = (string) $review->getId();

        $subject = $review->getProfessorSubject()->getSubject();
        $degree = $subject->getDegree();

        $o->id = $rid;
        $o->username = $review->getUser()->getUsername();
        $o->userId = (string) $review->getUser()->getId();
        $o->date = $review->getCreatedAt()->format('Y-m-d');
        $o->subjectName = $subject->getName();
        $o->subjectIri = '/api/subjects/'.$subject->getId();
        $o->degreeIri = '/api/degrees/'.$degree->getId();
        $o->degreeName = $degree->getName();

        $o->likeCount = $counts[$rid] ?? 0;
        $o->likedByMe = $likedByMe[$rid] ?? false;

        $o->scoreGlobal = $review->getScoreGlobal();
        $o->scoreDifficulty = $review->getScoreDifficulty();
        $o->scoreWorkload = $review->getScoreWorkload();
        $o->scoreExamDifficulty = $review->getScoreExamDifficulty();

        $o->attendanceMandatory = $review->getAttendanceMandatory();
        $o->attendanceCountsForGrade = $review->getAttendanceCountsForGrade();
        $o->manyAssignments = $review->getManyAssignments();
        $o->assignmentsWeightMoreThanExam = $review->getAssignmentsWeightMoreThanExam();
        $o->allowsNotesInExam = $review->getAllowsNotesInExam();
        $o->participationBoostsGrade = $review->getParticipationBoostsGrade();
        $o->explainsWell = $review->getExplainsWell();
        $o->accessible = $review->getAccessible();
        $o->examIsTest = $review->getExamIsTest();
        $o->givesSecondChances = $review->getGivesSecondChances();
        $o->followsFixedSyllabus = $review->getFollowsFixedSyllabus();
        $o->gradesQuickly = $review->getGradesQuickly();

        $o->repeatsOldExams = $review->getRepeatsOldExams();
        $o->wrongAnswerPenalty = $review->getWrongAnswerPenalty();
        $o->wrongAnswerPenaltyAmount = $review->getWrongAnswerPenaltyAmount();
        $o->reusesOldQuestions = $review->getReusesOldQuestions();
        $o->givesClosedSyllabus = $review->getGivesClosedSyllabus();
        $o->unexpectedExams = $review->getUnexpectedExams();
        $o->sharesSampleExams = $review->getSharesSampleExams();
        $o->allowsCalculatorFormulaSheet = $review->getAllowsCalculatorFormulaSheet();
        $o->roundsUpFinalGrade = $review->getRoundsUpFinalGrade();

        $o->hasPartialExams = $review->getHasPartialExams();
        $o->savesPartialGrades = $review->getSavesPartialGrades();
        $o->assignmentsBoostGradeALot = $review->getAssignmentsBoostGradeALot();
        $o->hasFinalExam = $review->getHasFinalExam();
        $o->canPassWithoutAttending = $review->getCanPassWithoutAttending();
        $o->extraPoints = $review->getExtraPoints();
        $o->averagesEvenIfFail = $review->getAveragesEvenIfFail();
        $o->reputationHard = $review->getReputationHard();

        $o->takesAttendance = $review->getTakesAttendance();
        $o->attendanceFrequency = $review->getAttendanceFrequency();
        $o->penalizesSpelling = $review->getPenalizesSpelling();
        $o->allowsLateSubmissions = $review->getAllowsLateSubmissions();
        $o->requiresTutoringSessions = $review->getRequiresTutoringSessions();
        $o->hasRecordedClassesOrOnlineMaterial = $review->getHasRecordedClassesOrOnlineMaterial();

        $o->tags = $tags[$rid] ?? [];

        return $o;
    }
}
