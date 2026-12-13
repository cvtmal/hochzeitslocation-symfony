<?php

declare(strict_types=1);

namespace App\Inquiries\Command;

/**
 * Stores an inquiry, or finds the row it repeats; the handler returns a `SubmittedInquiry`.
 * `eventDate` is `Y-m-d` or null; `budget` is a `Budget` code or null; `batchId` joins the rows
 * of one `/anfrage` batch (#74) and is null for a single inquiry.
 */
final readonly class SubmitInquiry
{
    public function __construct(
        public string $venueId,
        public string $venueSlug,
        public string $locale,
        public string $occasion,
        public int $guests,
        public ?string $eventDate,
        public string $message,
        public string $firstName,
        public string $lastName,
        public string $email,
        public ?string $phone,
        public ?string $budget,
        public ?string $batchId = null,
    ) {
    }
}
