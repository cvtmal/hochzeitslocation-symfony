<?php

declare(strict_types=1);

namespace App\Venues\ReadModel;

/**
 * A published venue as the batch inquiry (`/anfrage`, #74) sees it: whom to write to, and
 * whether the venue takes inquiries at all (it has an inquiry address).
 */
final readonly class InquiryTarget
{
    public function __construct(
        public int $number,
        public string $id,
        public string $slug,
        public string $name,
        public bool $acceptsInquiries,
    ) {
    }
}
