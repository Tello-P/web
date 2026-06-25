<?php

namespace App\State;

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\ReviewOutput;
use App\Entity\Review;
use App\Repository\ReviewRepository;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Uid\Uuid;

/**
 * @implements ProviderInterface<ReviewOutput>
 */
final class ReviewOutputProvider implements ProviderInterface
{
    public function __construct(private readonly ReviewRepository $reviews)
    {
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
                return array_map(self::map(...), $this->reviews->findAllVisibleByProfessor(Uuid::fromString($professorId)));
            }

            return array_map(self::map(...), $this->reviews->findAllVisible());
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

        return null !== $review ? self::map($review) : null;
    }

    public static function map(Review $review): ReviewOutput
    {
        $o = new ReviewOutput();
        $o->id = (string) $review->getId();
        $o->username = $review->getUser()->getUsername();
        $o->date = $review->getCreatedAt()->format('Y-m-d');
        $o->subjectName = $review->getProfessorSubject()->getSubject()->getName();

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

        return $o;
    }
}
