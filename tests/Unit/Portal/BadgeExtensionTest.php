<?php

declare(strict_types=1);

namespace App\Tests\Unit\Portal;

use App\Portal\Twig\BadgeExtension;
use PHPUnit\Framework\TestCase;

final class BadgeExtensionTest extends TestCase
{
    public function test_the_three_codes_link_the_home_page_of_the_configured_host(): void
    {
        $codes = new BadgeExtension('https://hochzeitslocation.ch/')->badgeEmbedCodes();

        self::assertSame([
            [
                'key' => 'hell',
                'code' => '<a href="https://hochzeitslocation.ch/"><img src="https://hochzeitslocation.ch/badge/hochzeitslocation-hell.svg" alt="hochzeitslocation.ch" width="210" height="56"></a>',
            ],
            [
                'key' => 'dunkel',
                'code' => '<a href="https://hochzeitslocation.ch/"><img src="https://hochzeitslocation.ch/badge/hochzeitslocation-dunkel.svg" alt="hochzeitslocation.ch" width="210" height="56"></a>',
            ],
            [
                'key' => 'text',
                'code' => '<a href="https://hochzeitslocation.ch/">hochzeitslocation.ch</a>',
            ],
        ], $codes);
    }

    public function test_the_host_is_the_configured_one(): void
    {
        $codes = new BadgeExtension('http://localhost:8080')->badgeEmbedCodes();

        self::assertStringContainsString('href="http://localhost:8080/"', $codes[0]['code']);
        self::assertStringContainsString('src="http://localhost:8080/badge/hochzeitslocation-hell.svg"', $codes[0]['code']);
        self::assertStringNotContainsString('hochzeitslocation.ch/', $codes[2]['code']);
    }

    public function test_a_target_is_escaped(): void
    {
        $codes = new BadgeExtension('https://hochzeitslocation.ch')->badgeEmbedCodes('https://hochzeitslocation.ch/location/a?x=1&y="2"');

        foreach ($codes as $code) {
            self::assertStringContainsString('href="https://hochzeitslocation.ch/location/a?x=1&amp;y=&quot;2&quot;"', $code['code'], $code['key']);
        }
    }

    public function test_a_path_target_is_joined_to_the_configured_host(): void
    {
        $codes = new BadgeExtension('https://hochzeitslocation.ch/')->badgeEmbedCodes('/location/schloss-seeblick');

        foreach ($codes as $code) {
            self::assertStringContainsString('href="https://hochzeitslocation.ch/location/schloss-seeblick"', $code['code'], $code['key']);
        }
    }
}
