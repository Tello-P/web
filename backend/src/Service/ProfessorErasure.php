<?php

namespace App\Service;

use App\Entity\DataRequest;
use App\Entity\Professor;
use App\Entity\Report;
use App\Entity\University;
use App\Entity\User;
use App\Enum\CatalogStatus;
use App\Enum\DataRequestStatus;
use App\Enum\ProfessorStatus;
use App\Enum\ReportStatus;
use App\Repository\DataRequestRepository;
use App\Repository\ProfessorRepository;
use App\Repository\ProfessorSubjectRepository;
use App\Repository\ReportRepository;

/**
 * Supresión de un docente (art. 17 RGPD), salvo sus reseñas, que retira
 * DataRequestResolutionProcessor. Después de esto su nombre no queda en ninguna
 * tabla: ni en la ficha, ni en las denuncias, ni en las solicitudes. Solo queda
 * una huella que impide volver a proponerlo (SuppressedNames).
 *
 * Hay que llamarla con el filtro soft_delete apagado: alcanza también las
 * denuncias de reseñas ya borradas.
 */
final class ProfessorErasure
{
    // Sin símbolos: Professor::$fullName no los admite.
    public const ERASED_NAME = 'Datos suprimidos por solicitud RGPD';
    private const ERASED_REQUESTER = 'Datos suprimidos';

    public function __construct(
        private readonly ProfessorRepository $professors,
        private readonly ProfessorSubjectRepository $professorSubjects,
        private readonly ReportRepository $reports,
        private readonly DataRequestRepository $dataRequests,
        private readonly ReportCloser $reportCloser,
        private readonly SuppressedNames $suppressedNames,
        private readonly Notifier $notifier,
    ) {
    }

    public function erase(Professor $professor, DataRequest $resolved, User $admin): void
    {
        $name = $professor->getFullName();
        $universities = $this->universitiesOf($professor);

        $this->suppressedNames->block($name, $universities);

        $erased = [$professor, ...$this->unpublishedDuplicatesOf($professor, $universities)];

        // Antes de cambiar el nombre: es lo que se busca en los textos.
        $this->eraseReports($erased, $name, $admin);
        $this->eraseDataRequests($erased, $name, $resolved, $admin);

        foreach ($erased as $each) {
            $this->eraseProfessor($each);
        }
    }

    /**
     * Supresión de quien no tiene ficha ni cuenta: lo único suyo es el correo que
     * dejó en denuncias y solicitudes, y lo que escribió en ellas.
     */
    public function eraseContact(DataRequest $resolved): void
    {
        $email = mb_strtolower($resolved->getRequesterEmail());

        foreach ($this->reports->findAll() as $report) {
            if ($email === mb_strtolower($report->getContactEmail() ?? '')) {
                $report->setContactEmail(null)->setReasonOtherText(null);
            }
        }
        foreach ($this->dataRequests->findAll() as $request) {
            // Una pendiente sobre una ficha se atiende aparte.
            if ($request !== $resolved && \in_array($request->getStatus(), [DataRequestStatus::Pending, DataRequestStatus::InReview], true)) {
                continue;
            }
            if ($email === mb_strtolower($request->getRequesterEmail())) {
                self::forget($request);
            }
        }
    }

    public static function forget(DataRequest $request): void
    {
        $request->setRequesterName(self::ERASED_REQUESTER)
            ->setRequesterEmail('')
            ->setRequesterMessage(null)
            ->setAbout(null)
            ->setResolutionNote(null);
    }

    private function eraseProfessor(Professor $professor): void
    {
        // Rejected y no Hidden: de ahí no se puede volver a publicar.
        $professor->setFullName(self::ERASED_NAME)
            ->setStatus(ProfessorStatus::Rejected)
            ->setNeedsReview(false);

        foreach ($this->professorSubjects->findBy(['professor' => $professor]) as $link) {
            $link->setStatus(CatalogStatus::Rejected);
        }
    }

    /**
     * @return list<University>
     */
    private function universitiesOf(Professor $professor): array
    {
        $universities = [];
        foreach ($this->professorSubjects->findBy(['professor' => $professor]) as $link) {
            $university = $link->getSubject()->getDegree()->getUniversity();
            $universities[(string) $university->getId()] = $university;
        }

        if ([] === $universities && null !== $proposer = $professor->getCreatedBy()?->getUniversity()) {
            return [$proposer];
        }

        return array_values($universities);
    }

    /**
     * Propuestas repetidas de la misma persona (sin aprobar o rechazadas), que
     * conservarían el nombre. Una ficha publicada con el mismo nombre no se
     * toca: puede ser otra persona, y eso lo decide un admin.
     *
     * @param list<University> $universities
     *
     * @return list<Professor>
     */
    private function unpublishedDuplicatesOf(Professor $professor, array $universities): array
    {
        $name = SuppressedNames::normalize($professor->getFullName());
        $duplicates = [];

        foreach ($this->professors->findBy(['status' => [ProfessorStatus::Pending, ProfessorStatus::Rejected]]) as $other) {
            if ($other === $professor || SuppressedNames::normalize($other->getFullName()) !== $name) {
                continue;
            }

            $otherUniversities = $this->universitiesOf($other);
            if ([] === $universities || [] === $otherUniversities || [] !== array_uintersect($otherUniversities, $universities, static fn (University $a, University $b): int => strcmp((string) $a->getId(), (string) $b->getId()))) {
                $duplicates[] = $other;
            }
        }

        return $duplicates;
    }

    /**
     * @param list<Professor> $erased
     */
    private function eraseReports(array $erased, string $name, User $admin): void
    {
        foreach ($this->reports->findAll() as $report) {
            $isTheirs = \in_array(self::professorOf($report), $erased, true);

            if ($isTheirs && ReportStatus::Pending === $report->getStatus()) {
                $this->reportCloser->close($report, ReportStatus::Resolved, $admin);
            }

            if ($isTheirs || SuppressedNames::mentions($report->getReasonOtherText(), $name) || SuppressedNames::mentions($report->getResolutionNote(), $name)) {
                $report->setReasonOtherText(null)->setResolutionNote(null);
            }

            // El correo de quien denunció puede ser el del propio docente.
            if ($isTheirs) {
                $report->setContactEmail(null);
            }
        }
    }

    private static function professorOf(Report $report): ?Professor
    {
        return $report->getProfessor() ?? $report->getReview()?->getProfessorSubject()->getProfessor();
    }

    /**
     * El solicitante es el propio docente: de cada solicitud suya queda qué pidió
     * y cuándo se resolvió, no quién era.
     *
     * @param list<Professor> $erased
     */
    private function eraseDataRequests(array $erased, string $name, DataRequest $resolved, User $admin): void
    {
        $email = mb_strtolower($resolved->getRequesterEmail());

        foreach ($this->dataRequests->findAll() as $request) {
            $isTheirs = $request === $resolved
                || \in_array($request->getProfessor(), $erased, true)
                || (null === $request->getProfessor() && mb_strtolower($request->getRequesterEmail()) === $email);

            if (!$isTheirs) {
                if (SuppressedNames::mentions($request->getRequesterMessage(), $name)) {
                    $request->setRequesterMessage(null);
                }
                if (SuppressedNames::mentions($request->getAbout(), $name)) {
                    $request->setAbout(null);
                }
                if (SuppressedNames::mentions($request->getResolutionNote(), $name)) {
                    $request->setResolutionNote(null);
                }
                continue;
            }

            if ($request !== $resolved && \in_array($request->getStatus(), [DataRequestStatus::Pending, DataRequestStatus::InReview], true)) {
                $this->notifier->queue(
                    $request->getRequesterEmail(),
                    'Hemos cerrado tu solicitud en DocentRate',
                    "Hola:\n\nLa ficha a la que se refería tu solicitud ya no existe: se han borrado sus datos. Por eso la hemos cerrado, sin que tengas que hacer nada más.",
                );
                $request->setStatus(DataRequestStatus::Resolved)
                    ->setResolvedBy($admin)
                    ->setResolvedAt(new \DateTimeImmutable());
            }

            self::forget($request);
        }
    }
}
