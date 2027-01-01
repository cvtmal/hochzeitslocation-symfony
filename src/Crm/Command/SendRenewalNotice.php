<?php

declare(strict_types=1);

namespace App\Crm\Command;

use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;

/**
 * «Hinweis senden» (S41): the mail about the running term, the record of it, and the admin's task for the next invoice.
 * `id` is that of the record when this term has none yet. `body` still holds `{contract.price}`, and
 * `{contact.first_name}` when the form could not know it. `amountRappen` is the price of the next term.
 * `expectedEndOn` is the end the text was filled with; null is an unreadable one and never matches. The handler answers
 * the mail's `EmailStatus`.
 */
final readonly class SendRenewalNotice implements AuditableCommand
{
    public function __construct(
        public string $id,
        public string $dealId,
        public string $contactId,
        public string $subject,
        public string $body,
        public int $amountRappen,
        public ?\DateTimeImmutable $expectedEndOn,
        public string $actingUserId,
    ) {
    }

    public function auditSubject(): AuditSubject
    {
        return new AuditSubject('deal', $this->dealId);
    }

    public function auditSummary(): array
    {
        return ['contract_end_on' => $this->expectedEndOn?->format('Y-m-d'), 'amount_rappen' => $this->amountRappen];
    }
}
