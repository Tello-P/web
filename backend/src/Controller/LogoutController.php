<?php

namespace App\Controller;

use Gesdinet\JWTRefreshTokenBundle\Model\RefreshTokenManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class LogoutController
{
    public function __construct(
        private readonly RefreshTokenManagerInterface $refreshTokenManager,
        #[Autowire(env: 'bool:COOKIE_SECURE')]
        private readonly bool $cookieSecure,
    ) {
    }

    #[Route('/logout', name: 'app_logout', methods: ['POST'])]
    public function __invoke(Request $request): Response
    {
        $tokenString = $request->cookies->get('refresh_token');

        if (null !== $tokenString) {
            $refreshToken = $this->refreshTokenManager->get($tokenString);
            if (null !== $refreshToken) {
                $this->refreshTokenManager->delete($refreshToken);
            }
        }

        $response = new JsonResponse(null, Response::HTTP_NO_CONTENT);
        $response->headers->clearCookie('refresh_token', '/', null, $this->cookieSecure, true, 'lax');

        return $response;
    }
}
