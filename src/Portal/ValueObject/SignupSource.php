<?php

declare(strict_types=1);

namespace App\Portal\ValueObject;

use App\Venues\ValueObject\Package;
use Symfony\Component\HttpFoundation\InputBag;

/**
 * What a sign-up link carries (#131): `quelle` names the newsletter or the page it stands in, `paket` the paid package
 * its button was for. Anybody can write a query, so a value that is not ours counts as none and is no error.
 */
final readonly class SignupSource
{
    private function __construct(
        public ?string $source,
        public ?Package $package,
    ) {
    }

    /**
     * @param InputBag<string> $query
     */
    public static function fromQuery(InputBag $query): self
    {
        $values = $query->all();
        $source = $values['quelle'] ?? null;
        $package = $values['paket'] ?? null;
        $package = \is_string($package) ? Package::tryFrom($package) : null;

        return new self(
            \is_string($source) && 1 === preg_match('/\A[a-z0-9-]{1,40}\z/', $source) ? $source : null,
            Package::Free === $package ? null : $package,
        );
    }
}
