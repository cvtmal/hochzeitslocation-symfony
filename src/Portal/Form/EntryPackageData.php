<?php

declare(strict_types=1);

namespace App\Portal\Form;

use App\Venues\ValueObject\Package;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * The screen «Paket». No `EntryScreenData`: the choice is a wish, the location keeps its package (`PackageWish`).
 */
final class EntryPackageData
{
    public function __construct(
        #[Assert\NotNull(message: 'package_request.package.required')]
        public ?Package $package = null,
    ) {
    }
}
