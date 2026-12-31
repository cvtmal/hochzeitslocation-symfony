<?php

declare(strict_types=1);

namespace App\Crm\Command;

use App\Venues\ValueObject\Package;

/**
 * Turns a package request from the price page or the entry flow into a timeline entry on the Location and a task to
 * answer it (#67), from `RecordPackageRequestListener`. Not auditable: it is a visitor's action, and the timeline entry is its record.
 * Both ids come from the listener before dispatch; `$package` is the paid package the event carries.
 */
final readonly class RecordPackageRequest
{
    public const int DUE_AFTER_DAYS = 2;

    public function __construct(
        public string $activityId,
        public string $taskId,
        public string $companyId,
        public Package $package,
        public string $name,
        public string $location,
        public string $email,
        public ?string $phone,
        public ?string $message,
    ) {
    }
}
