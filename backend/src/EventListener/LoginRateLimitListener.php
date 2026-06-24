<?php

namespace App\EventListener;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\RateLimiter\RateLimiterFactory;

/**
 * Sprint 6 (I6.3): /login lo atiende el firewall json_login de Symfony, sin
 * un controller propio donde inyectar un limiter — por eso el límite vive
 * en un listener temprano sobre kernel.request, antes de que el firewall
 * intente autenticar. Clave por IP, no por email: limitar por email
 * permitiría a un atacante bloquear el login de otra persona a propósito
 * (denegación de servicio dirigida), y además no protegería contra
 * fuerza bruta probando muchos emails distintos desde la misma IP.
 */
final class LoginRateLimitListener implements EventSubscriberInterface
{
    public function __construct(
        private readonly RateLimiterFactory $loginLimiter,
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

        $limiter = $this->loginLimiter->create($request->getClientIp() ?? 'unknown');
        if (!$limiter->consume(1)->isAccepted()) {
            throw new TooManyRequestsHttpException(null, 'Demasiados intentos de inicio de sesión. Inténtalo más tarde.');
        }
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::REQUEST => ['onKernelRequest', 9999]];
    }
}
