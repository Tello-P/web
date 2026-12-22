<?php

namespace App\EventListener;

use App\Entity\User;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\RateLimiter\RateLimiterFactory;

/**
 * Sprint 6 (I6.3): /login lo atiende el firewall json_login de Symfony, sin
 * un controller propio donde inyectar un limiter — por eso el límite vive
 * en un listener temprano sobre kernel.request, antes de que el firewall
 * intente autenticar. Dos límites:
 *
 * - Por IP, holgado: un campus entero sale a internet por la misma dirección.
 * - Por IP + correo, estricto: frena la fuerza bruta contra una cuenta. Nunca
 *   solo por correo: permitiría bloquear a propósito el acceso de otra persona.
 */
final class LoginRateLimitListener implements EventSubscriberInterface
{
    public function __construct(
        private readonly RateLimiterFactory $loginLimiter,
        private readonly RateLimiterFactory $loginAccountLimiter,
    ) {
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        if ('/login' !== $request->getPathInfo() || !$request->isMethod('POST')) {
            return;
        }

        $ip = $request->getClientIp() ?? 'unknown';
        $email = $this->emailOf($request);

        if (!$this->loginLimiter->create($ip)->consume(1)->isAccepted()
            || (null !== $email && !$this->loginAccountLimiter->create(hash('sha256', $ip.'|'.$email))->consume(1)->isAccepted())) {
            throw new TooManyRequestsHttpException(null, 'Demasiados intentos de inicio de sesión. Inténtalo más tarde.');
        }
    }

    /** Normalizado como al buscar la cuenta: cambiar mayúsculas no da más intentos. */
    private function emailOf(Request $request): ?string
    {
        $payload = json_decode($request->getContent(), true);
        $email = \is_array($payload) ? ($payload['email'] ?? null) : null;

        return \is_string($email) ? User::normalizeEmail($email) : null;
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::REQUEST => ['onKernelRequest', 9999]];
    }
}
