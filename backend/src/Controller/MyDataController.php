<?php

namespace App\Controller;

use App\Entity\DataRequest;
use App\Entity\Report;
use App\Entity\Review;
use App\Entity\ReviewLike;
use App\Entity\User;
use App\Service\ReviewOutputMapper;
use App\State\MyProposalsProvider;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Derecho de acceso y portabilidad de quien tiene cuenta: todo lo que hay unido a
 * ella, al momento. Pide la contraseña: junta el correo con sus reseñas, y una
 * sesión abierta en un ordenador ajeno no puede bastar para leerlo.
 */
final class MyDataController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly RateLimiterFactory $loginAccountLimiter,
        private readonly ReviewOutputMapper $reviewOutput,
        private readonly MyProposalsProvider $proposals,
    ) {
    }

    #[Route('/api/me/export', name: 'app_me_export', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function __invoke(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        if (!$this->loginAccountLimiter->create('export|'.$user->getId())->consume(1)->isAccepted()) {
            throw new TooManyRequestsHttpException(null, 'Demasiados intentos. Espera un minuto.');
        }

        $password = json_decode($request->getContent(), true)['password'] ?? null;
        if (!\is_string($password) || !$this->passwordHasher->isPasswordValid($user, $password)) {
            return new JsonResponse(['errors' => ['password' => 'La contraseña no es correcta.']], Response::HTTP_FORBIDDEN);
        }

        $response = new JsonResponse($this->dataOf($user));
        $response->setEncodingOptions($response->getEncodingOptions() | \JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    /**
     * @return array<string, mixed>
     */
    private function dataOf(User $user): array
    {
        // También las que borró: siguen guardadas, aunque nadie las vea.
        $filters = $this->entityManager->getFilters();
        $filterWasEnabled = $filters->isEnabled('soft_delete');
        if ($filterWasEnabled) {
            $filters->disable('soft_delete');
        }

        try {
            $reviews = $this->entityManager->getRepository(Review::class)->findBy(['user' => $user], ['id' => 'ASC']);
            $outputs = $this->reviewOutput->mapMany($reviews);

            return [
                'cuenta' => [
                    'id' => (string) $user->getId(),
                    'correo' => $user->getEmail(),
                    'universidad' => $user->getUniversity()?->getName(),
                    'suspendida' => $user->isBanned(),
                ],
                'resenas' => array_map(static fn (Review $review, object $output): array => get_object_vars($output) + [
                    'creada' => $review->getCreatedAt()->format(\DATE_ATOM),
                    'borrada' => $review->getDeletedAt()?->format(\DATE_ATOM),
                ], $reviews, $outputs),
                'utiles' => array_map(static fn (ReviewLike $like): string => (string) $like->getReview()->getPublicId(), $this->entityManager->getRepository(ReviewLike::class)->findBy(['user' => $user])),
                'propuestas_pendientes' => $this->proposals->of($user),
                'denuncias' => array_map(static fn (Report $report): array => [
                    'fecha' => $report->getCreatedAt()->format(\DATE_ATOM),
                    'motivo' => $report->getReason()->value,
                    'explicacion' => $report->getReasonOtherText(),
                    'correo_de_contacto' => $report->getContactEmail(),
                    'estado' => $report->getStatus()->value,
                ], $this->entityManager->getRepository(Report::class)->findBy(['reporter' => $user], ['id' => 'ASC'])),
                'solicitudes' => array_map(static fn (DataRequest $dataRequest): array => [
                    'fecha' => $dataRequest->getCreatedAt()->format(\DATE_ATOM),
                    'tipo' => $dataRequest->getType()->value,
                    'mensaje' => $dataRequest->getRequesterMessage(),
                    'estado' => $dataRequest->getStatus()->value,
                ], $this->entityManager->getRepository(DataRequest::class)->findBy(['account' => $user], ['id' => 'ASC'])),
            ];
        } finally {
            if ($filterWasEnabled) {
                $filters->enable('soft_delete');
            }
        }
    }
}
