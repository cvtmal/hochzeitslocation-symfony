<?php

declare(strict_types=1);

namespace App\Tests\Unit\Seo;

use App\Seo\AboutPageJsonLd;
use PHPUnit\Framework\TestCase;

final class AboutPageJsonLdTest extends TestCase
{
    public function test_the_about_page_is_about_the_organization_by_reference(): void
    {
        self::assertSame([
            '@context' => 'https://schema.org',
            '@type' => 'AboutPage',
            'url' => 'https://example.ch/ueber-uns',
            'about' => ['@id' => 'https://example.ch/#organization'],
        ], AboutPageJsonLd::build('https://example.ch/ueber-uns', 'https://example.ch/'));
    }
}
