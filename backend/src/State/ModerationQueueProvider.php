<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\ModerationQueueItem;
use App\Entity\Degree;
use App\Entity\Professor;
use App\Entity\ProfessorSubject;
use App\Entity\Report;
use App\Entity\Review;
use App\Entity\Subject;
use App\Entity\User;
use App\Enum\CatalogStatus;
use App\Repository\DegreeRepository;
use App\Repository\ProfessorRepository;
use App\Repository\ProfessorSubjectRepository;
use App\Repository\ReportRepository;
use App\Repository\ReviewRepository;
use App\Repository\SubjectRepository;
use App\Service\ReviewOutputMapper;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Symfony\Component\Uid\Uuid;

/**
 * GET /admin/moderation. Primero lo denunciado, que ya es público y lleva el
 * aviso puesto; después los picos de reseñas, que caducan solos; y al final lo
 * que propusieron los usuarios, con los padres antes que lo que cuelga de ellos
 * (un vínculo no se puede aprobar sin docente y asignatura publicados).
 *
 * @implements ProviderInterface<ModerationQueueItem>
 */
final class ModerationQueueProvider implements ProviderInterface
{
    public const SPIKE_REVIEWS = 10;

    public function __construct(
        private readonly ProfessorRepository $professors,
        private readonly DegreeRepository $degrees,
        private readonly SubjectRepository $subjects,
        private readonly ProfessorSubjectRepository $professorSubjects,
        private readonly ReviewRepository $reviews,
        private readonly ReportRepository $reports,
        private readonly ReviewOutputMapper $reviewOutput,
    ) {
    }

    /**
     * @param array<string, mixed> $uriVariables
     * @param array<string, mixed> $context
     *
     * @return list<ModerationQueueItem>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        return $this->items();
    }

    /**
     * @return list<ModerationQueueItem>
     */
    public function items(): array
    {
        $reports = $this->pendingReports();
        $pending = ['status' => CatalogStatus::Pending];

        return [
            ...$this->reportedItems($this->professors, $reports['professor'], $this->professorItem(...)),
            ...$this->reportedItems($this->reviews, $reports['review'], $this->reviewItem(...)),
            ...$this->reportedItems($this->subjects, $reports['subject'], $this->subjectItem(...)),
            ...$this->reportedItems($this->degrees, $reports['degree'], $this->degreeItem(...)),
            ...$this->spikes(),
            ...array_map($this->degreeItem(...), $this->degrees->findBy($pending, ['id' => 'ASC'])),
            ...array_map($this->subjectItem(...), $this->subjects->findBy($pending, ['id' => 'ASC'])),
            // Un docente denunciado ya ha salido arriba.
            ...array_map($this->professorItem(...), array_values(array_filter(
                $this->professors->findBy(['needsReview' => true], ['id' => 'ASC']),
                static fn (Professor $p): bool => !isset($reports['professor'][(string) $p->getId()]),
            ))),
            ...array_map($this->linkItem(...), $this->professorSubjects->findBy($pending, ['id' => 'ASC'])),
        ];
    }

    /**
     * @return array{professor: array<string, list<Report>>, review: array<string, list<Report>>, subject: array<string, list<Report>>, degree: array<string, list<Report>>}
     */
    private function pendingReports(): array
    {
        $grouped = ['professor' => [], 'review' => [], 'subject' => [], 'degree' => []];

        foreach ($this->reports->findPending() as $report) {
            // Solo el id: la reseña puede estar borrada, y cargarla fallaría.
            match (true) {
                null !== $report->getProfessor() => $grouped['professor'][(string) $report->getProfessor()->getId()][] = $report,
                null !== $report->getReview() => $grouped['review'][(string) $report->getReview()->getId()][] = $report,
                null !== $report->getSubject() => $grouped['subject'][(string) $report->getSubject()->getId()][] = $report,
                null !== $report->getDegree() => $grouped['degree'][(string) $report->getDegree()->getId()][] = $report,
                default => null,
            };
        }

        return $grouped;
    }

    /**
     * @template T of Professor|Review|Subject|Degree
     *
     * @param ServiceEntityRepository<T>       $repository
     * @param array<string, list<Report>>      $reportsById
     * @param callable(T): ModerationQueueItem $toItem
     *
     * @return list<ModerationQueueItem>
     */
    private function reportedItems(ServiceEntityRepository $repository, array $reportsById, callable $toItem): array
    {
        if ([] === $reportsById) {
            return [];
        }

        $items = [];
        $ids = array_map(static fn (string $id): Uuid => Uuid::fromString($id), array_keys($reportsById));
        foreach ($repository->findBy(['id' => $ids], ['id' => 'ASC']) as $entity) {
            $item = $toItem($entity);
            $item->reported = true;
            $item->reports = array_map(static fn (Report $r): array => [
                'id' => (string) $r->getId(),
                'reason' => $r->getReason()->value,
                'text' => $r->getReasonOtherText(),
                'createdAt' => $r->getCreatedAt()->format(\DATE_ATOM),
            ], $reportsById[(string) $entity->getId()]);
            $items[] = $item;
        }

        return $items;
    }

    /**
     * Muchas reseñas de golpe sobre un docente suelen ser una campaña. Es solo un
     * aviso: no oculta nada y desaparece al cabo de un día.
     *
     * @return list<ModerationQueueItem>
     */
    private function spikes(): array
    {
        $items = [];
        foreach ($this->reviews->countRecentByProfessor(new \DateTimeImmutable('-24 hours'), self::SPIKE_REVIEWS) as $id => $count) {
            $professor = $this->professors->find($id);
            if (null === $professor) {
                continue;
            }

            $items[] = self::about($professor, self::item('spike', $professor->getId(), $professor->getFullName(), sprintf('%d reseñas en las últimas 24 horas', $count), $professor->getStatus()->value, null));
        }

        return $items;
    }

    private function professorItem(Professor $professor): ModerationQueueItem
    {
        $places = [];
        foreach ($this->professorSubjects->findBy(['professor' => $professor], ['id' => 'ASC']) as $link) {
            $places[] = $link->getSubject()->getName().' · '.self::placeOf($link->getSubject()->getDegree());
        }

        return self::about($professor, self::item('professor', $professor->getId(), $professor->getFullName(), implode('; ', $places), $professor->getStatus()->value, $professor->getCreatedBy()));
    }

    private function degreeItem(Degree $degree): ModerationQueueItem
    {
        return self::item('degree', $degree->getId(), $degree->getName(), $degree->getUniversity()->getName(), $degree->getStatus()->value, $degree->getCreatedBy());
    }

    private function subjectItem(Subject $subject): ModerationQueueItem
    {
        return self::item('subject', $subject->getId(), $subject->getName(), sprintf('Curso %d · %s', $subject->getYear(), self::placeOf($subject->getDegree())), $subject->getStatus()->value, $subject->getCreatedBy());
    }

    private function linkItem(ProfessorSubject $link): ModerationQueueItem
    {
        return self::about($link->getProfessor(), self::item('professor_subject', $link->getId(), $link->getProfessor()->getFullName().' en '.$link->getSubject()->getName(), self::placeOf($link->getSubject()->getDegree()), $link->getStatus()->value, $link->getCreatedBy()));
    }

    private function reviewItem(Review $review): ModerationQueueItem
    {
        $link = $review->getProfessorSubject();

        $item = self::item('review', $review->getId(), sprintf('Reseña sobre %s', $link->getProfessor()->getFullName()), $link->getSubject()->getName().' · '.self::placeOf($link->getSubject()->getDegree()), $review->getStatus()->value, null);
        $item->review = $this->reviewOutput->mapWithAuthor($review);

        return self::about($link->getProfessor(), $item);
    }

    private static function about(Professor $professor, ModerationQueueItem $item): ModerationQueueItem
    {
        $item->professor = ['id' => (string) $professor->getId(), 'fullName' => $professor->getFullName()];

        return $item;
    }

    private static function placeOf(Degree $degree): string
    {
        return $degree->getName().' · '.$degree->getUniversity()->getName();
    }

    private static function item(string $type, Uuid $id, string $summary, string $context, string $status, ?User $author): ModerationQueueItem
    {
        $item = new ModerationQueueItem();
        $item->type = $type;
        $item->id = (string) $id;
        $item->summary = $summary;
        $item->context = $context;
        $item->status = $status;
        $item->proposedBy = null === $author || \in_array('ROLE_ADMIN', $author->getRoles(), true) ? null : ['id' => (string) $author->getId()];

        return $item;
    }
}
