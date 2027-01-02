<?php

declare(strict_types=1);

namespace App\Crm\Mailer;

use App\Crm\ValueObject\OfferConfirmationNotice;
use App\Shared\Translation\EnabledLocale;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Mime\Exception\RfcComplianceException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The mail to the sales person, or to everybody, after a venue confirmed its offer (S40): one each, sent after the
 * commit. A failure is logged and stops neither the next mail nor the page: the venue has confirmed, and task and
 * notification say the same. The log names the deal, never the failure's message, which can quote an address.
 */
final class OfferConfirmationMailer
{
    public function __construct(
        private readonly CrmMailer $mailer,
        private readonly TranslatorInterface $translator,
        private readonly EnabledLocale $locales,
        private readonly UrlGeneratorInterface $urls,
        private readonly LoggerInterface $logger,
        #[Autowire('%site.name%')]
        private readonly string $siteName,
    ) {
    }

    public function send(OfferConfirmationNotice $notice): void
    {
        $subject = $this->translator->trans('offer.mail.subject', ['company' => $notice->company], 'crm', $this->locales->default());
        $body = $this->translator->trans('offer.mail.body', [
            'company' => $notice->company,
            'url' => $this->urls->generate('admin_crm_deals_show', ['id' => $notice->dealId], UrlGeneratorInterface::ABSOLUTE_URL),
        ], 'crm', $this->locales->default());

        foreach ($notice->emails as $email) {
            try {
                $this->mailer->send($email, null, $subject, $body, $this->siteName);
            } catch (TransportExceptionInterface|RfcComplianceException|HandlerFailedException $exception) {
                $cause = $exception instanceof HandlerFailedException ? $exception->getPrevious() ?? $exception : $exception;
                $this->logger->error('Deal {deal}: the mail about the confirmed offer failed ({exception_class} at {file}:{line}).', [
                    'deal' => $notice->dealId,
                    'exception_class' => $cause::class,
                    'file' => $cause->getFile(),
                    'line' => $cause->getLine(),
                ]);
            }
        }
    }
}
