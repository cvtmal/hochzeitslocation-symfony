<?php

declare(strict_types=1);

namespace App\Inquiries\Mailer;

use App\Inquiries\Entity\Inquiry;
use App\Shared\Twig\SwissFormatExtension;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Exception\RfcComplianceException;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The two mails of an inquiry (IQ-2): to the venue with the guest as Reply-To, and a copy to
 * the guest. A batch from `/anfrage` (#74) gets one confirmation for all its venues instead of
 * the copy per row. From comes from MAILER_FROM (config/packages/mailer.yaml), the text part from
 * `EmailHtmlToTextConverter`. The context holds values, never the entity, so a transport stays
 * possible (.claude/rules/cqrs.md); `email` is Twig's name for the message itself.
 *
 * `INQUIRY_RECIPIENT_OVERRIDE` (IQ-4) redirects the venue mail only: the guest copy and the batch
 * confirmation go to the address the tester typed. Null and '' both mean no override.
 */
final class InquiryMailer
{
    public const ORIGINAL_RECIPIENT_HEADER = 'X-Inquiry-Original-Recipient';

    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly TranslatorInterface $translator,
        private readonly SwissFormatExtension $format,
        #[Autowire('%site.contact_email%')]
        private readonly string $contactEmail,
        #[Autowire('%env(default::INQUIRY_RECIPIENT_OVERRIDE)%')]
        private readonly ?string $recipientOverride,
    ) {
    }

    /**
     * @return string the real envelope recipient, for `inquiries.delivered_to`
     *
     * @throws TransportExceptionInterface a transport error
     * @throws HandlerFailedException      any other failure in the mail pipeline
     * @throws RfcComplianceException      an address `Address` refuses at build time
     */
    public function sendToVenue(Inquiry $inquiry): string
    {
        $override = (string) $this->recipientOverride;
        $recipient = '' === $override ? $inquiry->recipientEmail() : $override;
        $guestName = $inquiry->firstName().' '.$inquiry->lastName();
        $eventDate = $inquiry->eventDate();
        $subjectParameters = [
            'venue' => $inquiry->venueName(),
            'name' => $guestName,
            'guests' => $this->format->number($inquiry->guestCount()),
        ];
        // Without a date the subject names none: what the guest left out is not shown.
        $subject = null === $eventDate
            ? $this->translator->trans('email.venue.subject_undated', $subjectParameters, 'inquiries', $inquiry->locale())
            : $this->translator->trans('email.venue.subject', $subjectParameters + ['date' => $this->format->date($eventDate)], 'inquiries', $inquiry->locale());

        $message = (new TemplatedEmail())
            ->to($recipient)
            ->replyTo(new Address($inquiry->email(), $guestName))
            ->subject($subject)
            ->htmlTemplate('inquiries/email/venue.html.twig')
            ->locale($inquiry->locale())
            ->context($this->context($inquiry));

        if ('' !== $override) {
            $message->getHeaders()->addTextHeader(self::ORIGINAL_RECIPIENT_HEADER, $inquiry->recipientEmail());
        }

        $this->mailer->send($message);

        return $recipient;
    }

    /**
     * @throws TransportExceptionInterface a transport error
     * @throws HandlerFailedException      any other failure in the mail pipeline
     * @throws RfcComplianceException      an address `Address` refuses at build time
     */
    public function sendToGuest(Inquiry $inquiry): void
    {
        $this->mailer->send((new TemplatedEmail())
            ->to($inquiry->email())
            ->replyTo($this->contactEmail)
            ->subject($this->translator->trans('email.guest.subject', ['venue' => $inquiry->venueName()], 'inquiries', $inquiry->locale()))
            ->htmlTemplate('inquiries/email/guest.html.twig')
            ->locale($inquiry->locale())
            ->context($this->context($inquiry)));
    }

    /**
     * One mail to the couple naming every venue of the batch. The rows share the guest's fields,
     * so the first row gives the address, the locale and the facts.
     *
     * @param non-empty-list<Inquiry> $inquiries in the order the venues are named
     *
     * @throws TransportExceptionInterface a transport error
     * @throws HandlerFailedException      any other failure in the mail pipeline
     * @throws RfcComplianceException      an address `Address` refuses at build time
     */
    public function sendBatchConfirmation(array $inquiries): void
    {
        $first = $inquiries[0];
        $venues = array_map(
            static fn (Inquiry $inquiry): array => ['name' => $inquiry->venueName(), 'slug' => $inquiry->venueSlug()],
            $inquiries,
        );

        $this->mailer->send((new TemplatedEmail())
            ->to($first->email())
            ->replyTo($this->contactEmail)
            ->subject($this->translator->trans('email.batch.subject', ['count' => \count($inquiries)], 'inquiries', $first->locale()))
            ->htmlTemplate('inquiries/email/guest_batch.html.twig')
            ->locale($first->locale())
            ->context(['venues' => $venues] + $this->context($first)));
    }

    /**
     * @return array<string, mixed>
     */
    private function context(Inquiry $inquiry): array
    {
        return [
            'venue_name' => $inquiry->venueName(),
            'venue_slug' => $inquiry->venueSlug(),
            'occasion' => $inquiry->occasion(),
            'guests' => $inquiry->guestCount(),
            'event_date' => $inquiry->eventDate(),
            'budget' => $inquiry->budget(),
            'message' => $inquiry->message(),
            'first_name' => $inquiry->firstName(),
            'last_name' => $inquiry->lastName(),
            'guest_email' => $inquiry->email(),
            'phone' => $inquiry->phone(),
        ];
    }
}
