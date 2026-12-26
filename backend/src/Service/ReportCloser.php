<?php

namespace App\Service;

use App\Entity\Degree;
use App\Entity\Professor;
use App\Entity\Report;
use App\Entity\Review;
use App\Entity\Subject;
use App\Entity\User;
use App\Enum\ReportStatus;
use App\Repository\ReportRepository;

/**
 * Único sitio donde se cierra una denuncia: la marca y encola el aviso con la
 * decisión para quien dejó un contacto. No hace flush ni envía: lo hace quien
 * llama, en la misma transacción que la decisión sobre el contenido.
 */
final class ReportCloser
{
    public function __construct(
        private readonly ReportRepository $reports,
        private readonly Notifier $notifier,
    ) {
    }

    public function close(Report $report, ReportStatus $status, User $admin): void
    {
        $report->setStatus($status)
            ->setResolvedBy($admin)
            ->setResolvedAt(new \DateTimeImmutable());

        if (null === $report->getContactEmail()) {
            return;
        }

        $this->notifier->queue(
            $report->getContactEmail(),
            'Hemos revisado tu denuncia en DocentRate',
            sprintf(
                "Hola:\n\nHemos revisado la denuncia que nos enviaste el %s. %s\n\nLa decisión la ha tomado una persona. Si no estás de acuerdo, puedes enviar otra denuncia con más información.",
                $report->getCreatedAt()->format('d/m/Y'),
                ReportStatus::Resolved === $status
                    ? 'Tenías razón y hemos tomado medidas. Gracias por avisar.'
                    : 'No hemos encontrado motivos para retirar el contenido, así que se queda como estaba.',
            ),
        );
    }

    public function closePendingOf(Professor|Subject|Degree|Review $target, ReportStatus $status, User $admin): void
    {
        $field = match (true) {
            $target instanceof Professor => 'professor',
            $target instanceof Subject => 'subject',
            $target instanceof Degree => 'degree',
            $target instanceof Review => 'review',
        };

        foreach ($this->reports->findBy([$field => $target, 'status' => ReportStatus::Pending]) as $report) {
            // La consulta mira la base: puede traer una ya cerrada en esta petición.
            if (ReportStatus::Pending === $report->getStatus()) {
                $this->close($report, $status, $admin);
            }
        }
    }
}
