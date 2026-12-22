<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\User;
use App\Repository\ReportRepository;
use App\Repository\ReviewCommentRepository;
use App\Repository\ReviewRepository;
use App\Service\ReviewAggregate;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * DELETE /api/users/{id}: baja de la propia cuenta (art. 17 RGPD).
 *
 * Hasta ahora el circuito formal de derechos (DataRequest) existía solo para
 * los profesores reseñados; un usuario registrado no tenía forma de irse. La
 * pantalla de ajustes remitía a un correo de soporte, con el mailer sin
 * configurar.
 *
 * Qué hace exactamente, porque "borrar la cuenta" es ambiguo:
 *
 * - Las reseñas se borran lógicamente y salen de la media del profesor
 *   (vía ReviewAggregate, que ya sabe cuáles contaban).
 * - Los comentarios se borran de verdad: son texto libre y no tienen borrado
 *   lógico, así que anonimizar al autor dejaría la prosa publicada.
 * - La fila de usuario se conserva pero anonimizada. No se borra porque
 *   reviews, comentarios y denuncias la referencian con FK NO ACTION: un
 *   DELETE físico se llevaría por delante el histórico de moderación, que es
 *   precisamente lo que permite defenderse de un abuso posterior.
 * - Las denuncias que hizo se mantienen sin su correo de contacto: ya no apuntan a una persona
 *   identificable, y borrarlas dejaría a los denunciados sin el rastro de
 *   por qué se moderó su contenido.
 *
 * @implements ProcessorInterface<User, null>
 */
final class UserDeletionProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ReviewRepository $reviews,
        private readonly ReviewCommentRepository $comments,
        private readonly ReviewAggregate $aggregate,
        private readonly ReportRepository $reports,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): null
    {
        if ($data->isDeleted()) {
            throw new ConflictHttpException('Esta cuenta ya está dada de baja.');
        }

        // Se guarda ANTES de anonimizar: los refresh tokens se indexan por el
        // identificador con el que se inició sesión, que es el email real.
        // Leerlo después devolvería ya el email sustituido y no borraría nada.
        $identifier = $data->getUserIdentifier();

        // El filtro soft_delete oculta las reseñas ya borradas, y aquí hay que
        // alcanzarlas todas para poder retirar sus comentarios.
        $filters = $this->entityManager->getFilters();
        $filterWasEnabled = $filters->isEnabled('soft_delete');
        if ($filterWasEnabled) {
            $filters->disable('soft_delete');
        }

        try {
            $reviews = $this->reviews->findBy(['user' => $data]);

            foreach ($reviews as $review) {
                if (null === $review->getDeletedAt()) {
                    $this->aggregate->removeIfCounted($review);
                    $review->setDeletedAt(new \DateTime());
                }
            }

            foreach ($this->comments->findBy(['user' => $data]) as $comment) {
                $this->entityManager->remove($comment);
            }
        } finally {
            if ($filterWasEnabled) {
                $filters->enable('soft_delete');
            }
        }

        $this->reports->forgetContactOf($data);
        $data->anonymize();

        $this->entityManager->flush();

        // El refresh token vive en una cookie HttpOnly que el navegador
        // seguirá enviando: se invalida borrando las filas del usuario, o la
        // sesión sobreviviría a la baja durante hasta 30 días.
        $this->entityManager->getConnection()->executeStatement(
            'DELETE FROM refresh_tokens WHERE username = :username',
            ['username' => $identifier],
        );

        return null;
    }
}
