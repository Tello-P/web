<?php

namespace App\EventListener;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Activa el SoftDeleteFilter para tráfico HTTP (Sprint 3, I3.1). Deliberado:
 * comandos de consola y fixtures NO pasan por kernel.request, así que ven
 * las Review borradas lógicamente sin necesidad de deshabilitar nada.
 */
#[AsEventListener(event: KernelEvents::REQUEST)]
final class SoftDeleteFilterListener
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    public function __invoke(RequestEvent $event): void
    {
        $this->entityManager->getFilters()->enable('soft_delete');
    }
}
