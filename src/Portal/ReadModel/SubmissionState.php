<?php

declare(strict_types=1);

namespace App\Portal\ReadModel;

use App\Portal\ValueObject\SubmissionStatus;
use App\Venues\ValueObject\Package;

final readonly class SubmissionState
{
    public function __construct(
        public SubmissionStatus $status,
        public ?string $rejectReason,
        public ?Package $requestedPackage,
        /** Sets the price of the first year (`PackageOrder`); null until the first submit, and for a package asked for before #131. */
        public ?\DateTimeImmutable $firstSubmittedAt,
    ) {
    }
}
