<?php

declare(strict_types=1);

namespace App\Inquiries\CommandHandler;

use App\Inquiries\Command\ConfirmInquiryBatch;
use App\Inquiries\Entity\Inquiry;
use App\Inquiries\Mailer\InquiryMailer;
use App\Inquiries\Repository\InquiryRepository;
use App\Inquiries\ValueObject\MailStatus;
use App\Shared\Messenger\CommandHandlerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Exception\HandlerFailedException;

/**
 * The couple's one confirmation for a batch (#74), in place of the guest copy per row that
 * `DeliverInquiryHandler` leaves out for batch rows. It names only the venues that got the
 * inquiry (venue mail `sent`) and are not confirmed yet (guest mail `pending`), and records the
 * outcome on each of them, so a second dispatch sends nothing.
 *
 * The rows are claimed in id order, so two confirmations of one batch run in sequence and the
 * second reads what the first recorded. The venue mails are out when this runs, so a failure of
 * the confirmation is an outcome, not an error: it is caught whatever it is, recorded as
 * `failed` and logged like `DeliverInquiryHandler` logs a failed guest copy, once per row.
 */
final class ConfirmInquiryBatchHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly InquiryRepository $inquiries,
        private readonly InquiryMailer $mailer,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(ConfirmInquiryBatch $command): void
    {
        $ids = array_values(array_unique($command->inquiryIds));
        $claimOrder = $ids;
        sort($claimOrder);
        $claimed = [];
        foreach ($claimOrder as $id) {
            $claimed[$id] = $this->inquiries->claim($id);
        }

        $rows = [];
        foreach ($ids as $id) {
            $inquiry = $claimed[$id];
            if (MailStatus::Sent === $inquiry->venueMailStatus() && MailStatus::Pending === $inquiry->guestMailStatus()) {
                $rows[] = $inquiry;
            }
        }
        if ([] === $rows) {
            return;
        }

        try {
            $this->mailer->sendBatchConfirmation($rows);
        } catch (\Throwable $exception) {
            $this->record($rows, MailStatus::Failed);
            foreach ($rows as $inquiry) {
                $this->logFailure($inquiry->id(), $exception);
            }

            return;
        }

        $this->record($rows, MailStatus::Sent);
    }

    /**
     * @param list<Inquiry> $rows
     */
    private function record(array $rows, MailStatus $status): void
    {
        $now = $this->clock->now();
        foreach ($rows as $inquiry) {
            $inquiry->recordGuestMail($status, $now);
        }
    }

    private function logFailure(string $inquiryId, \Throwable $exception): void
    {
        $cause = $exception instanceof HandlerFailedException ? $exception->getPrevious() ?? $exception : $exception;
        $this->logger->error('Inquiry {inquiry}: the {mail} mail failed ({exception_class} at {file}:{line}).', [
            'inquiry' => $inquiryId,
            'mail' => 'guest',
            'exception_class' => $cause::class,
            'file' => $cause->getFile(),
            'line' => $cause->getLine(),
        ]);
    }
}
