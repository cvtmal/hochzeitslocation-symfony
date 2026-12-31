<?php

declare(strict_types=1);

namespace App\Contributions\Mailer;

use App\Contributions\Entity\Invitation;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Mime\Exception\RfcComplianceException;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The mail with the personal link (R-89). A failure is logged without the address, the name or the token.
 */
final class InvitationMailer
{
    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly TranslatorInterface $translator,
        private readonly LoggerInterface $logger,
        #[Autowire('%site.contact_email%')]
        private readonly string $contactEmail,
    ) {
    }

    /**
     * @return bool false when the invitation has no address or the mail did not go
     */
    public function send(Invitation $invitation): bool
    {
        $email = $invitation->email();
        if (null === $email) {
            return false;
        }

        try {
            $this->mailer->send((new TemplatedEmail())
                ->to($email)
                ->replyTo($this->contactEmail)
                ->subject($this->translator->trans('mail.subject', [], 'contributions'))
                ->htmlTemplate('contributions/email/invitation.html.twig')
                ->context([
                    'name' => $invitation->name(),
                    'kind' => $invitation->kind()->value,
                    'token' => $invitation->token(),
                    'expiresAt' => $invitation->expiresAt(),
                ]));

            return true;
        } catch (TransportExceptionInterface|RfcComplianceException|HandlerFailedException $exception) {
            $cause = $exception instanceof HandlerFailedException ? $exception->getPrevious() ?? $exception : $exception;
            $this->logger->error('Invitation {invitation}: the mail failed ({exception_class} at {file}:{line}).', [
                'invitation' => $invitation->id(),
                'exception_class' => $cause::class,
                'file' => $cause->getFile(),
                'line' => $cause->getLine(),
            ]);

            return false;
        }
    }
}
