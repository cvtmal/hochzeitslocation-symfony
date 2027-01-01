<?php

declare(strict_types=1);

namespace App\Crm\Command;

use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;
use App\Venues\ValueObject\Package;

/**
 * «Angebot senden» (S38): the mail with the personal link, and the offer behind it. `subject` and `body` still hold
 * `{offer.link}`, and `{contact.first_name}` when the form could not know it. The expected values are what the text was
 * filled with; null is an unreadable one and never matches. The handler answers the mail's `EmailStatus`. The summary
 * names neither the recipient nor the text, as `SendCrmEmail`'s.
 */
final readonly class SendDealOffer implements AuditableCommand
{
    public function __construct(
        public string $id,
        public string $dealId,
        public string $contactId,
        public string $subject,
        public string $body,
        public ?Package $expectedPackage,
        public ?int $expectedAmountRappen,
        public string $actingUserId,
    ) {
    }

    public function auditSubject(): AuditSubject
    {
        return new AuditSubject('deal', $this->dealId);
    }

    public function auditSummary(): array
    {
        return ['package' => $this->expectedPackage?->value, 'amount_rappen' => $this->expectedAmountRappen];
    }
}
