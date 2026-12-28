<?php

declare(strict_types=1);

namespace App\Tests\Integration\Search;

use App\Search\LandingPageHeading;
use App\Search\ReadModel\LandingPageView;
use App\Shared\ValueObject\LandingPageType;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The heading of a landing page: staff's h1, else the default of its type.
 */
final class LandingPageHeadingTest extends KernelTestCase
{
    #[DataProvider('pages')]
    public function test_the_h1_wins_over_the_default_of_the_pages_type(string $name, LandingPageType $type, ?string $h1, string $expected): void
    {
        $heading = self::getContainer()->get(LandingPageHeading::class);
        self::assertInstanceOf(LandingPageHeading::class, $heading);

        self::assertSame($expected, $heading->for($this->page($name, $type, $h1)));
    }

    /**
     * @return iterable<string, array{string, LandingPageType, ?string, string}>
     */
    public static function pages(): iterable
    {
        yield 'staff text' => ['Zürich', LandingPageType::Region, 'Hochzeitslocations in Zürich', 'Hochzeitslocations in Zürich'];
        yield 'region without a text' => ['Zürich', LandingPageType::Region, null, 'Hochzeitslocations Zürich'];
        yield 'kind without a text' => ['Schloss & Burg', LandingPageType::Kind, null, 'Schloss & Burg: Hochzeitslocations'];
        yield 'combination without a text' => ['Hochzeitssaal Zürich', LandingPageType::Combo, null, 'Hochzeitssaal Zürich: Hochzeitslocations'];
    }

    private function page(string $name, LandingPageType $type, ?string $h1): LandingPageView
    {
        return new LandingPageView(
            id: '',
            slug: 'seite',
            name: $name,
            type: $type,
            regionSlug: null,
            criteria: [],
            parentSlug: null,
            indexable: true,
            title: null,
            metaDescription: null,
            h1: $h1,
            intro: null,
            sections: [],
            faq: [],
            updatedAt: new \DateTimeImmutable('@0'),
        );
    }
}
