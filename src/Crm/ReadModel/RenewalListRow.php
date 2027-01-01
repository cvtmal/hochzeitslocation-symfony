<?php

declare(strict_types=1);

namespace App\Crm\ReadModel;

use App\Venues\ValueObject\Package;

/**
 * One contract of the page «Verlängerungen» (#127, S41). `noticeSentAt` and its recipient are those of the running term,
 * null while none went; `cancelledAt` is the day its cancellation was recorded. `hasRecipient`: the Location has a
 * contact with an address. `renews`: the Eintrag carries the package (`CarriedPackage`); without it the contract ends by
 * itself and has neither a notice nor a cancellation. It names no price.
 */
final readonly class RenewalListRow
{
    public function __construct(
        public string $dealId,
        public string $dealName,
        public string $companyId,
        public string $companyName,
        public ?Package $package,
        public \DateTimeImmutable $contractEndOn,
        public \DateTimeImmutable $cancelUntil,
        public ?\DateTimeImmutable $noticeSentAt,
        public ?string $noticeRecipientName,
        public bool $hasRecipient,
        public ?\DateTimeImmutable $cancelledAt,
        public bool $renews,
    ) {
    }
}
