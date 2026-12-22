<?php

namespace App\Service;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Avisos por correo que acompañan a una acción ya guardada (denuncias,
 * solicitudes, propuestas del catálogo). Se encolan durante la acción y salen
 * con send(), después del flush: si la escritura falla no se avisa de nada, y
 * si falla el correo no se pierde la acción.
 *
 * Los textos nunca llevan el nombre de un docente ni lo que escribió nadie: un
 * buzón ajeno queda fuera del alcance de una supresión, y los formularios
 * públicos servirían para enviar mensajes a terceros.
 */
final class Notifier implements ResetInterface
{
    /** @var list<array{to: string, subject: string, text: string}> */
    private array $queue = [];

    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly LoggerInterface $logger,
        private readonly RateLimiterFactory $contactAckLimiter,
        #[Autowire(env: 'MAIL_FROM')]
        private readonly string $mailFrom,
        #[Autowire(env: 'ADMIN_EMAIL')]
        private readonly string $adminEmail,
        #[Autowire(env: 'FRONTEND_BASE_URL')]
        private readonly string $frontendBaseUrl,
    ) {
    }

    public function queue(string $to, string $subject, string $text): void
    {
        $this->queue[] = ['to' => $to, 'subject' => $subject, 'text' => $text."\n\nDocentRate\n"];
    }

    /**
     * Acuse a una dirección que alguien ha escrito en un formulario público, y
     * que puede no ser suya: con un tope por destinatario, para que no sirva
     * para llenar el buzón de otra persona.
     */
    public function queueAcknowledgement(string $to, string $subject, string $text): void
    {
        if ($this->contactAckLimiter->create(hash('sha256', mb_strtolower($to)))->consume(1)->isAccepted()) {
            $this->queue($to, $subject, $text);
        }
    }

    /** Sin ADMIN_EMAIL no se avisa a nadie: queda la cola de la web. */
    public function queueForAdmin(string $subject, string $text): void
    {
        if ('' !== $this->adminEmail) {
            $this->queue($this->adminEmail, $subject, $text."\n\n".rtrim($this->frontendBaseUrl, '/').'/admin');
        }
    }

    public function send(): void
    {
        $queue = $this->queue;
        $this->queue = [];

        foreach ($queue as $mail) {
            try {
                $this->mailer->send((new Email())
                    ->from($this->mailFrom)
                    ->to($mail['to'])
                    ->subject($mail['subject'])
                    ->text($mail['text']));
            } catch (\Throwable $e) {
                // Solo la clase: el mensaje del transporte lleva la dirección.
                $this->logger->error('No se pudo enviar un aviso por correo.', ['error' => $e::class]);
            }
        }
    }

    public function reset(): void
    {
        $this->queue = [];
    }
}
