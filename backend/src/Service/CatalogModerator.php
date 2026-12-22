<?php

namespace App\Service;

use App\Entity\CatalogItem;
use App\Entity\Degree;
use App\Entity\Professor;
use App\Entity\ProfessorSubject;
use App\Entity\Subject;
use App\Entity\User;
use App\Enum\CatalogStatus;
use App\Enum\ProfessorStatus;
use App\Enum\ReportStatus;
use App\Repository\ProfessorSubjectRepository;
use App\Repository\SubjectRepository;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Aprobar y rechazar lo que proponen los usuarios. No hace flush ni envía los
 * correos: los deja encolados en Notifier.
 */
final class CatalogModerator
{
    public function __construct(
        private readonly SubjectRepository $subjects,
        private readonly ProfessorSubjectRepository $professorSubjects,
        private readonly ReportCloser $reportCloser,
        private readonly Notifier $notifier,
    ) {
    }

    public function approve(CatalogItem $item): void
    {
        if (CatalogStatus::Published === $item->getStatus()) {
            throw new ConflictHttpException('Este elemento ya está publicado.');
        }

        // Publicar algo que cuelga de un padre sin aprobar enseñaría a medias
        // lo que todavía no se ha revisado.
        match (true) {
            $item instanceof ProfessorSubject => $this->requirePublishedParents($item),
            $item instanceof Subject => CatalogStatus::Published === $item->getDegree()->getStatus()
                || throw new ConflictHttpException('Aprueba antes el grado al que pertenece la asignatura.'),
            default => null,
        };

        $wasPending = CatalogStatus::Pending === $item->getStatus();
        $item->setStatus(CatalogStatus::Published);

        if ($wasPending) {
            $this->notifyAuthor($item, true);
        }
    }

    public function reject(CatalogItem $item, User $admin): void
    {
        if (CatalogStatus::Rejected === $item->getStatus()) {
            throw new ConflictHttpException('Este elemento ya está rechazado.');
        }

        $this->rejectOne($item);

        if ($item instanceof Degree || $item instanceof Subject) {
            $this->rejectPendingOf($item);
            $this->reportCloser->closePendingOf($item, ReportStatus::Resolved, $admin);
        }
    }

    /**
     * Lo pendiente que cuelga de algo rechazado ya no se puede aprobar: se
     * rechaza con ello en vez de quedarse para siempre en la cola.
     */
    public function rejectPendingOf(Professor|Degree|Subject $parent): void
    {
        if ($parent instanceof Degree) {
            foreach ($this->subjects->findBy(['degree' => $parent]) as $subject) {
                if (CatalogStatus::Pending === $subject->getStatus()) {
                    $this->rejectOne($subject);
                }
                $this->rejectPendingOf($subject);
            }

            return;
        }

        $field = $parent instanceof Professor ? 'professor' : 'subject';
        foreach ($this->professorSubjects->findBy([$field => $parent, 'status' => CatalogStatus::Pending]) as $link) {
            $this->rejectOne($link);
        }
    }

    public function notifyAuthor(CatalogItem|Professor $item, bool $approved): void
    {
        $author = $item->getCreatedBy();
        if (null === $author || $author->isDeleted() || $author->isBanned()) {
            return;
        }

        // Sin el nombre del docente: ver Notifier.
        $what = match (true) {
            $item instanceof Degree => sprintf('el grado «%s»', $item->getName()),
            $item instanceof Subject => sprintf('la asignatura «%s»', $item->getName()),
            $item instanceof ProfessorSubject => sprintf('un docente en la asignatura «%s»', $item->getSubject()->getName()),
            default => 'una ficha de docente',
        };

        $approved
            ? $this->notifier->queue($author->getEmail(), 'Ya está publicado lo que propusiste', sprintf("Hola:\n\nPropusiste añadir %s. Lo hemos revisado y ya lo puede ver todo el mundo. ¡Gracias por ayudar a completar DocentRate!", $what))
            : $this->notifier->queue($author->getEmail(), 'No hemos publicado lo que propusiste', sprintf("Hola:\n\nPropusiste añadir %s. Lo hemos revisado y no lo vamos a publicar. Suele pasar cuando ya existe o cuando algún dato no cuadra.", $what));
    }

    private function rejectOne(CatalogItem $item): void
    {
        $wasPending = CatalogStatus::Pending === $item->getStatus();
        $item->setStatus(CatalogStatus::Rejected);

        if ($wasPending) {
            $this->notifyAuthor($item, false);
        }
    }

    private function requirePublishedParents(ProfessorSubject $link): void
    {
        $subject = $link->getSubject();

        if (ProfessorStatus::Published !== $link->getProfessor()->getStatus()
            || CatalogStatus::Published !== $subject->getStatus()
            || CatalogStatus::Published !== $subject->getDegree()->getStatus()) {
            throw new ConflictHttpException('Aprueba antes al docente y la asignatura: los dos tienen que estar publicados.');
        }
    }
}
