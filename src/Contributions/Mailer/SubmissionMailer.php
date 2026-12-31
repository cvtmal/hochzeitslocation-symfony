<?php

declare(strict_types=1);

namespace App\Contributions\Mailer;

use App\Contributions\ReadModel\UsableInvitation;
use App\Contributions\ValueObject\Profession;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Mime\Exception\RfcComplianceException;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The two mails after a questionnaire was sent (R-94), and the reminder before its videos are deleted. A failure is logged without an address, a name or the token.
 */
final class SubmissionMailer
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
     * To the person, at the address of the questionnaire. It has no link: that one only shows the thank-you page now.
     *
     * @param array<string, mixed> $answers in the stored form
     */
    public function sendConfirmation(UsableInvitation $invitation, array $answers): bool
    {
        return $this->deliver($invitation->id, 'submission_confirmation', fn (): TemplatedEmail => (new TemplatedEmail())
            ->to(self::text($answers, 'email'))
            ->replyTo($this->contactEmail)
            ->subject($this->translator->trans('submission.mail.confirmation.subject.'.$invitation->kind->value, [], 'contributions'))
            ->context(['name' => self::text($answers, 'full_name'), 'kind' => $invitation->kind->value]));
    }

    /**
     * To staff; an answer to it goes to the person.
     *
     * @param array<string, mixed> $answers in the stored form
     */
    public function sendNotice(UsableInvitation $invitation, array $answers): bool
    {
        $name = self::text($answers, 'full_name');
        $location = $answers['location'] ?? null;

        return $this->deliver($invitation->id, 'submission_notice', fn (): TemplatedEmail => (new TemplatedEmail())
            ->to($this->contactEmail)
            ->replyTo(self::text($answers, 'email'))
            ->subject($this->translator->trans('submission.mail.notice.subject', ['name' => $name], 'contributions'))
            ->context([
                'id' => $invitation->id,
                'name' => $name,
                'profession' => Profession::tryFrom(self::text($answers, 'profession')),
                'topic' => $invitation->topic,
                'location' => \is_array($location) ? self::text($location, 'text') : '',
            ]));
    }

    /**
     * To staff.
     *
     * @param list<string>       $videos      the names of the files
     * @param \DateTimeImmutable $deletionDay see `VideoRetention`
     */
    public function sendVideoReminder(string $invitationId, string $name, array $videos, \DateTimeImmutable $deletionDay): bool
    {
        return $this->deliver($invitationId, 'video_reminder', fn (): TemplatedEmail => (new TemplatedEmail())
            ->to($this->contactEmail)
            ->subject($this->translator->trans('submission.mail.video_reminder.subject', ['name' => $name], 'contributions'))
            ->context(['id' => $invitationId, 'name' => $name, 'videos' => $videos, 'deletion_day' => $deletionDay]));
    }

    /**
     * @param callable(): TemplatedEmail $compose an address may be refused while the mail is put together
     */
    private function deliver(string $invitationId, string $template, callable $compose): bool
    {
        try {
            $this->mailer->send($compose()->htmlTemplate("contributions/email/{$template}.html.twig"));

            return true;
        } catch (TransportExceptionInterface|RfcComplianceException|HandlerFailedException $exception) {
            $cause = $exception instanceof HandlerFailedException ? $exception->getPrevious() ?? $exception : $exception;
            $this->logger->error('Invitation {invitation}: the mail {mail} failed ({exception_class} at {file}:{line}).', [
                'invitation' => $invitationId,
                'mail' => $template,
                'exception_class' => $cause::class,
                'file' => $cause->getFile(),
                'line' => $cause->getLine(),
            ]);

            return false;
        }
    }

    /**
     * @param array<mixed> $answers
     */
    private static function text(array $answers, string $code): string
    {
        $answer = $answers[$code] ?? null;

        return \is_string($answer) ? $answer : '';
    }
}
