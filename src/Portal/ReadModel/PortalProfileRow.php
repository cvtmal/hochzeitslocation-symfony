<?php

declare(strict_types=1);

namespace App\Portal\ReadModel;

use App\Venues\ValueObject\Package;

final readonly class PortalProfileRow
{
    public function __construct(
        public string $firstName,
        public string $lastName,
        public ?string $phone,
        public string $email,
        public bool $active,
        /** The paid package the sign-up link was for (#131). */
        public ?Package $signupPackage,
    ) {
    }
}
