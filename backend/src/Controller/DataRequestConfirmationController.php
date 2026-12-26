<?php

namespace App\Controller;

use App\Repository\DataRequestRepository;
use App\Service\Notifier;
use App\State\DataRequestProcessor;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * El enlace del acuse. Demuestra que el buzón es de quien envió la solicitud;
 * quién es esa persona lo acredita después un admin.
 */
final class DataRequestConfirmationController
{
    public function __construct(
        private readonly DataRequestRepository $dataRequests,
        private readonly EntityManagerInterface $entityManager,
        private readonly Notifier $notifier,
    ) {
    }

    #[Route('/api/data_requests/confirm', name: 'app_data_request_confirm', methods: ['POST'])]
    public function __invoke(Request $request): JsonResponse
    {
        $token = json_decode($request->getContent(), true)['token'] ?? null;
        $dataRequest = \is_string($token) && '' !== $token
            ? $this->dataRequests->findOneBy(['emailTokenHash' => hash('sha256', $token)])
            : null;

        if (null === $dataRequest) {
            return new JsonResponse(['detail' => 'Este enlace no es válido.'], Response::HTTP_BAD_REQUEST);
        }

        // Abrirlo dos veces no es un error ni avisa dos veces.
        if (null === $dataRequest->getEmailConfirmedAt()) {
            $dataRequest->confirmEmail();
            $this->entityManager->flush();
            $this->notifier->queueForAdmin(...DataRequestProcessor::adminNotice($dataRequest));
            $this->notifier->send();
        }

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }
}
