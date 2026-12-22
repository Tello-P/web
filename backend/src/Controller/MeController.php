<?php

namespace App\Controller;

use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/me', name: 'api_me', methods: ['GET'])]
#[IsGranted('ROLE_USER')]
final class MeController extends AbstractController
{
    public function __invoke(): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();
        $university = $user->getUniversity();

        return $this->json([
            'id' => (string) $user->getId(),
            'university' => null === $university ? null : [
                'id' => (string) $university->getId(),
                'name' => $university->getName(),
                'acronym' => $university->getAcronym(),
            ],
            'roles' => $user->getRoles(),
        ]);
    }
}
