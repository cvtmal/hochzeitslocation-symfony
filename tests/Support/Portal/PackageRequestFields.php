<?php

declare(strict_types=1);

namespace App\Tests\Support\Portal;

/**
 * A valid POST body of the package request on the price page: `_token` is the constant of the stateless CSRF
 * check, whose real test is the `Sec-Fetch-Site` header.
 */
final class PackageRequestFields
{
    /**
     * @param array<string, mixed> $overrides
     *
     * @return array{package_request: array<string, mixed>}
     */
    public static function valid(array $overrides = []): array
    {
        return ['package_request' => array_replace([
            'name' => 'Laura Keller',
            'location' => 'Schloss Seeblick',
            'email' => 'laura@seeblick.example.ch',
            'phone' => '044 123 45 67',
            'package' => 'standard',
            'message' => "Guten Tag\n\nWas ist im Paket alles dabei?",
            'website' => '',
            '_token' => 'csrf-token',
        ], $overrides)];
    }
}
