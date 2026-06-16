<?php

namespace App\Controller;

use Symfony\Component\Routing\Attribute\Route;

/**
 * Estas rutas existen solo para que el Router las resuelva (su prioridad de
 * kernel.request es mayor que la del firewall). Los firewalls "login" y "api"
 * (json_login / refresh-jwt) interceptan la petición antes de que el
 * controlador llegue a ejecutarse — ver config/packages/security.yaml.
 */
final class SecurityRoutesController
{
    #[Route('/login', name: 'app_login', methods: ['POST'])]
    public function login(): never
    {
        throw new \LogicException('El firewall "login" debe interceptar esta ruta antes de llegar aquí.');
    }

    #[Route('/token/refresh', name: 'app_token_refresh', methods: ['POST'])]
    public function refresh(): never
    {
        throw new \LogicException('El firewall "api" (refresh-jwt) debe interceptar esta ruta antes de llegar aquí.');
    }
}
