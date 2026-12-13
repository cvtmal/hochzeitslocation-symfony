<?php

declare(strict_types=1);

namespace App\Tests\Integration\Seo;

use App\Geo\ValueObject\Canton;
use App\Search\ReadModel\KnownTermsQuery;
use App\Search\ReadModel\LandingPageQuery;
use App\Search\ReadModel\LandingPageView;
use App\Search\ReadModel\ListingQuery;
use App\Search\ReadModel\SearchCriteria;
use App\Seo\Extension\LandingPagePreviewProvider;
use App\Seo\LandingPageMeta;
use App\Shared\Extension\LandingPagePreview;
use App\Shared\ValueObject\LandingPageType;
use App\Tests\Support\Search\LandingFixtures;
use App\Venues\Command\AssignVenueRegions;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\VenueKind;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\Messenger\MessageBusInterface;
use Zenstruck\Foundry\Test\Factories;

/**
 * LandingPagePreview (#76, P1) against the 52 seeded pages: the counts are the public page's
 * list sizes, and the facts of a page without texts are the public page's fallbacks. In a
 * transaction that tearDown rolls back; region membership comes from AssignVenueRegions.
 */
final class LandingPagePreviewProviderTest extends KernelTestCase
{
    use Factories;
    use LandingFixtures;

    private Connection $connection;
    private LandingPagePreview $preview;

    protected function setUp(): void
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $this->connection = $connection;
        $this->connection->beginTransaction();
        $preview = self::getContainer()->get(LandingPagePreview::class);
        self::assertInstanceOf(LandingPagePreview::class, $preview);
        $this->preview = $preview;
    }

    protected function tearDown(): void
    {
        if ($this->connection->isTransactionActive()) {
            $this->connection->rollBack();
        }
        parent::tearDown();
    }

    public function test_the_interface_resolves_to_the_seo_provider(): void
    {
        self::assertInstanceOf(LandingPagePreviewProvider::class, $this->preview);
    }

    public function test_every_stored_page_has_the_count_its_public_page_lists(): void
    {
        $this->inRegions($this->inCanton(Canton::ZH, 3));
        $this->inRegions($this->inCanton(Canton::BE, 2));

        $counts = $this->preview->venueCounts();

        self::assertCount(52, $counts);
        self::assertSame((int) $this->connection->fetchOne('SELECT count(*) FROM landing_pages'), \count($counts));
        self::assertSame(3, $counts['zuerich']);
        self::assertSame($this->listSize('zuerich'), $counts['zuerich']);
        self::assertSame(2, $counts['bern']);
        self::assertSame($this->listSize('zuerich/hochzeitssaal'), $counts['zuerich/hochzeitssaal']);
    }

    public function test_a_region_page_without_texts_has_the_public_pages_title_and_h1(): void
    {
        $this->inRegions($this->inCanton(Canton::ZH, 3));

        $facts = $this->preview->facts('zuerich', 'Zürich', LandingPageType::Region, 'zuerich', []);

        $page = $this->page('zuerich');
        $meta = $this->service(LandingPageMeta::class)->for($page, $this->listSize('zuerich'), false, 3);
        self::assertSame('/zuerich', $facts->path);
        self::assertSame(3, $facts->count);
        self::assertSame($meta->title, $facts->defaultTitle);
        self::assertSame('Hochzeitslocations Zürich: 3 Locations | Hochzeitslocation', $facts->defaultTitle);
        self::assertSame($meta->description, $facts->defaultDescription);
        self::assertSame('Hochzeitslocations Zürich', $facts->defaultH1);
    }

    public function test_an_unsaved_kind_page_is_counted_from_its_criteria(): void
    {
        $this->withKind($this->inCanton(Canton::BE, 2), VenueKind::Castle);
        $this->inCanton(Canton::BE, 1);

        $facts = $this->preview->facts('neue-schloesser', 'Neue Schlösser', LandingPageType::Kind, null, ['kind' => ['castle']]);

        self::assertSame('/neue-schloesser', $facts->path);
        self::assertSame(2, $facts->count);
        self::assertSame('Hochzeitslocations Neue Schlösser | Hochzeitslocation', $facts->defaultTitle);
        self::assertSame('Neue Schlösser: Hochzeitslocations', $facts->defaultH1);
    }

    public function test_a_combination_has_its_combo_path(): void
    {
        $facts = $this->preview->facts('bern/hochzeitssaal', 'Bern Hochzeitssaal', LandingPageType::Combo, 'bern', ['kind' => ['hall']]);

        self::assertSame('/bern/hochzeitssaal', $facts->path);
        self::assertSame(0, $facts->count);
    }

    /**
     * The cards the public page lists: its selection through ListingQuery::all().
     */
    private function listSize(string $slug): int
    {
        /** @var InputBag<string> $selection */
        $selection = new InputBag($this->page($slug)->selection());
        $criteria = SearchCriteria::fromQuery($selection, $this->service(KnownTermsQuery::class)->all());

        return \count($this->service(ListingQuery::class)->all($criteria, 'de')->cards);
    }

    private function page(string $slug): LandingPageView
    {
        $page = $this->service(LandingPageQuery::class)->bySlug($slug);
        self::assertInstanceOf(LandingPageView::class, $page);

        return $page;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function service(string $class): object
    {
        $service = self::getContainer()->get($class);
        self::assertInstanceOf($class, $service);

        return $service;
    }

    /**
     * @param list<Venue> $venues
     *
     * @return list<Venue>
     */
    private function inRegions(array $venues): array
    {
        $bus = $this->service(MessageBusInterface::class);
        foreach ($venues as $venue) {
            $bus->dispatch(new AssignVenueRegions($venue->number()));
        }

        return $venues;
    }
}
