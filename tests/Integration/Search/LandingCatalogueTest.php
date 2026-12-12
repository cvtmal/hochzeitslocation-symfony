<?php

declare(strict_types=1);

namespace App\Tests\Integration\Search;

use App\Search\ReadModel\LandingPage;
use App\Venues\ValueObject\VenueKind;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Translation\MessageCatalogueInterface;
use Symfony\Component\Translation\TranslatorBagInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Every kind of venue can become a landing page (#17, by kind since #59), so each VenueKind
 * needs a slug, a heading and an intro in the `search` catalogue: 13 × 3 keys and no other, so
 * a new kind fails here until its copy exists and a retired one takes its copy with it.
 */
final class LandingCatalogueTest extends KernelTestCase
{
    /** `{heading} | {site}` must fit SEO-1's 60 characters. */
    private const int MAX_HEADING = 36;

    /** The path segments of S18's «Kategorien-Mapping», column F, in VenueKind's order. */
    private const array SLUGS = [
        'hall' => 'hochzeitssaal',
        'restaurant' => 'restaurant',
        'hotel' => 'hotel',
        'castle' => 'schloss',
        'farm_barn' => 'bauernhof-scheune',
        'winery' => 'weingut',
        'villa' => 'villa',
        'ship' => 'schiff',
        'industrial_loft' => 'industrie-loft',
        'garden_pavilion' => 'garten-pavillon',
        'mountain_lodge' => 'berghaus-alp',
        'monastery_chapel' => 'kloster-kapelle',
        'special' => 'besondere',
    ];

    private TranslatorInterface $translator;

    protected function setUp(): void
    {
        $translator = self::getContainer()->get('translator');
        self::assertInstanceOf(TranslatorInterface::class, $translator);
        $this->translator = $translator;
    }

    public function test_every_kind_has_its_copy(): void
    {
        self::assertCount(13, VenueKind::cases());

        foreach (VenueKind::cases() as $kind) {
            foreach (['slug', 'heading', 'intro'] as $part) {
                $key = 'landing.kind.'.$kind->value.'.'.$part;
                self::assertNotSame($key, $this->translator->trans($key, ['count' => 5], 'search'), \sprintf('Missing %s in the search catalogue.', $key));
            }
        }
    }

    public function test_the_catalogue_holds_thirteen_kinds_with_three_keys_each_and_no_building(): void
    {
        self::assertInstanceOf(TranslatorBagInterface::class, $this->translator);
        $keys = array_keys($this->translator->getCatalogue('de')->all('search'.MessageCatalogueInterface::INTL_DOMAIN_SUFFIX));

        $expected = [];
        foreach (VenueKind::cases() as $kind) {
            foreach (['slug', 'heading', 'intro'] as $part) {
                $expected[] = 'landing.kind.'.$kind->value.'.'.$part;
            }
        }
        $kindKeys = array_values(array_filter($keys, static fn (string $key): bool => str_starts_with($key, 'landing.kind.')));
        sort($expected);
        sort($kindKeys);

        self::assertCount(39, $expected);
        self::assertSame($expected, $kindKeys);
        self::assertSame([], array_values(array_filter($keys, static fn (string $key): bool => str_starts_with($key, 'landing.building.'))), 'The building pages went with #59.');
    }

    public function test_the_slugs_are_the_thirteen_of_the_mapping(): void
    {
        self::assertSame(self::SLUGS, $this->kindSlugs());
    }

    public function test_kind_slugs_fit_the_route_and_are_unique(): void
    {
        $slugs = $this->kindSlugs();

        foreach ($slugs as $kind => $slug) {
            self::assertMatchesRegularExpression('~^'.LandingPage::SLUG_REQUIREMENT.'$~', $slug, $kind);
        }
        self::assertSame(array_values(array_unique($slugs)), array_values($slugs), 'Two kinds share a slug.');
    }

    public function test_kind_and_canton_slugs_are_disjoint(): void
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $cantonSlugs = $connection->fetchFirstColumn('SELECT slug FROM cantons');

        self::assertCount(27, $cantonSlugs);
        self::assertSame([], array_values(array_intersect($this->kindSlugs(), $cantonSlugs)), '/hochzeitslocations/{slug} resolves a canton first, so a kind would never be reached.');
    }

    public function test_headings_fit_a_title_and_intros_render(): void
    {
        foreach (VenueKind::cases() as $kind) {
            $heading = $this->translator->trans('landing.kind.'.$kind->value.'.heading', [], 'search');
            self::assertLessThanOrEqual(self::MAX_HEADING, mb_strlen($heading), $heading);

            foreach ([5, 100] as $count) {
                $intro = $this->translator->trans('landing.kind.'.$kind->value.'.intro', ['count' => $count], 'search');
                self::assertStringStartsWith($count.' ', $intro);
                self::assertLessThanOrEqual(200, mb_strlen($intro), $intro);
            }
        }
    }

    /**
     * @return array<string, string> kind → slug, in VenueKind's order
     */
    private function kindSlugs(): array
    {
        $slugs = [];
        foreach (VenueKind::cases() as $kind) {
            $slugs[$kind->value] = $this->translator->trans('landing.kind.'.$kind->value.'.slug', [], 'search');
        }

        return $slugs;
    }
}
