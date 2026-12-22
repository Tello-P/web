<?php

namespace App\EventListener;

use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Un choque con una restricción de la base ya daba 409, pero con la sentencia
 * SQL y sus valores en la respuesta. Se cambia por un mensaje que se entienda; el
 * original queda como causa, en el registro.
 */
#[AsEventListener(event: KernelEvents::EXCEPTION, priority: 100)]
final class ConstraintViolationListener
{
    public function __invoke(ExceptionEvent $event): void
    {
        $exception = $event->getThrowable();

        $message = match (true) {
            $exception instanceof ForeignKeyConstraintViolationException => 'No se puede borrar: hay contenido que depende de esto.',
            $exception instanceof UniqueConstraintViolationException => 'Ya existe uno igual.',
            default => null,
        };

        if (null !== $message) {
            $event->setThrowable(new ConflictHttpException($message, $exception));
        }
    }
}
