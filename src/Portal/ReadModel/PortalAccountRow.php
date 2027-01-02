<?php

declare(strict_types=1);

namespace App\Portal\ReadModel;

use App\Venues\ValueObject\Package;

final readonly class PortalAccountRow
{
    /**
     * @param ?Package                 $signupPackage the package of the link the person came through, no order
     * @param list<PortalAccountEntry> $entries       never empty
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $email,
        public ?string $phone,
        public bool $active,
        public \DateTimeImmutable $registeredAt,
        public ?string $source,
        public ?Package $signupPackage,
        public \DateTimeImmutable $lastActivityAt,
        public array $entries,
    ) {
    }
}
