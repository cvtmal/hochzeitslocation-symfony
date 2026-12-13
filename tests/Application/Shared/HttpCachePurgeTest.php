<?php

declare(strict_types=1);

namespace App\Tests\Application\Shared;

use App\Cms\Command\SaveLandingPage;
use App\Cms\Command\SaveTextBlock;
use App\Cms\ValueObject\ContentVersion;
use App\Shared\ValueObject\LandingPageType;
use App\Tests\Integration\Venues\DispatchesVenueCommands;
use App\Tests\Support\Cms\ResetsContentBlocks;
use App\Tests\Support\Http\PublicRouteFixtures;
use App\Tests\Support\Http\ThroughHttpCache;
use App\Tests\Support\Venues\DetailVenues;
use App\Venues\Command\ChangeVenuePackage;
use App\Venues\Command\ChangeVenueTexts;
use App\Venues\Command\DeleteVenue;
use App\Venues\Command\PurgeListingsCache;
use App\Venues\Command\PurgeVenueCache;
use App\Venues\Command\UnpublishVenue;
use App\Venues\ValueObject\Award;
use App\Venues\ValueObject\Package;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Test\Factories;

/**
 * S10, §19: a CMS save reaches every visitor at once, because each purge invalidates the whole store.
 * A page answers from HttpCache before the save and from the app after it.
 */
final class HttpCachePurgeTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use DispatchesVenueCommands;
    use Factories;
    use PublicRouteFixtures;
    use ResetsContentBlocks;
    use ThroughHttpCache;

    private const DETAIL = '/location/'.DetailVenues::FULL_SLUG;
    private const LISTING = '/locations';
    private const CANTON = '/zuerich';
    private const HOME = '/';
    private const SUMMARY = 'Ein frischer Satz, den noch kein Cache gesehen hat.';
    private const WEBSITE = 'https://seeblick.example';
    private const STAFF_TEXT = 'Ein Text aus dem CMS, den noch kein Cache gesehen hat.';

    private Connection $connection;
    private EntityManagerInterface $em;
    private int $number;

    protected function setUp(): void
    {
        self::mockTime(self::FROZEN_NOW);
        $kernel = self::bootKernel();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $this->em = $em;
        $this->connection = $em->getConnection();
        $this->connection->beginTransaction();
        $this->number = $this->seedPublicRoutes()['number'];
        $this->resetContentBlocks();
        $this->startHttpCache($kernel);
    }

    protected function tearDown(): void
    {
        $this->stopHttpCache();
        $this->resetContentBlocks();
        $this->em->clear();
        $this->connection->rollBack();
        parent::tearDown();
    }

    public function test_a_cms_save_replaces_the_cached_pages(): void
    {
        foreach ([self::DETAIL, self::LISTING, self::CANTON] as $page) {
            $this->assertTrace('miss/store', $this->get($page), $page);
            $this->assertTrace('fresh', $this->get($page), $page);
            self::assertStringNotContainsString(self::SUMMARY, (string) $this->get($page)->getContent());
        }

        $this->dispatch(new ChangeVenueTexts($this->number, $this->token($this->number), ['summary'], [
            'de' => ['summary' => self::SUMMARY, 'description' => null, 'metaDescription' => null, 'parkingText' => null],
        ]));

        foreach ([self::DETAIL, self::LISTING] as $page) {
            $response = $this->get($page);
            $this->assertTrace('miss/store', $response, $page);
            self::assertStringContainsString(self::SUMMARY, (string) $response->getContent(), $page);
        }
        // The landing page's lean card shows no summary (#66); the miss is the proof.
        $this->assertTrace('miss/store', $this->get(self::CANTON), self::CANTON);
    }

    /**
     * #26's ContentBlockWriter (both commands) purges through PurgeListingsCache; the footer
     * note sits on every page, so the detail page must miss too, not only the listing pages.
     */
    public function test_a_text_block_save_replaces_the_cached_pages(): void
    {
        foreach ([self::DETAIL, self::LISTING] as $page) {
            $this->get($page);
            $this->assertTrace('fresh', $this->get($page), $page);
        }

        $this->dispatch(new SaveTextBlock('footer.note', ['de' => self::STAFF_TEXT], $this->contentVersion(['footer.note']), ['de']));

        foreach ([self::DETAIL, self::LISTING] as $page) {
            $response = $this->get($page);
            $this->assertTrace('miss/store', $response, $page);
            self::assertStringContainsString(self::STAFF_TEXT, (string) $response->getContent(), $page);
        }
    }

    /** A landing page save (#66) purges through PurgeListingsCache, so the page itself misses. */
    public function test_a_landing_page_save_replaces_the_cached_landing_page(): void
    {
        $this->assertTrace('miss/store', $this->get(self::CANTON), self::CANTON);
        $this->assertTrace('fresh', $this->get(self::CANTON), self::CANTON);

        $id = $this->connection->fetchOne('SELECT id FROM landing_pages WHERE slug = ?', ['zuerich']);
        self::assertIsString($id);
        $this->dispatch(new SaveLandingPage(
            $id, 'zuerich', 'Zürich', LandingPageType::Region, 'zuerich', [], null,
            'hochzeitslocation zürich', true, null, null, null, self::STAFF_TEXT, [], [],
        ));

        $response = $this->get(self::CANTON);
        $this->assertTrace('miss/store', $response, self::CANTON);
        self::assertStringContainsString(self::STAFF_TEXT, (string) $response->getContent());
    }

    /** The first `fresh` is the automated half of "answers from the cache on a second request". */
    public function test_a_home_text_save_replaces_the_cached_home_page(): void
    {
        $this->assertTrace('miss/store', $this->get(self::HOME), self::HOME);
        $this->assertTrace('fresh', $this->get(self::HOME), self::HOME);

        $this->dispatch(new SaveTextBlock('home.text', ['de' => self::STAFF_TEXT], $this->contentVersion(['home.text']), ['de']));

        $response = $this->get(self::HOME);
        $this->assertTrace('miss/store', $response, self::HOME);
        self::assertStringContainsString(self::STAFF_TEXT, (string) $response->getContent());
    }

    public function test_a_venue_change_replaces_the_cached_home_page(): void
    {
        $this->assertTrace('miss/store', $this->get(self::HOME), self::HOME);
        $this->assertTrace('fresh', $this->get(self::HOME), self::HOME);

        $this->dispatch(new ChangeVenueTexts($this->number, $this->token($this->number), ['summary'], [
            'de' => ['summary' => self::SUMMARY, 'description' => null, 'metaDescription' => null, 'parkingText' => null],
        ]));

        $response = $this->get(self::HOME);
        $this->assertTrace('miss/store', $response, self::HOME);
        self::assertStringContainsString(self::SUMMARY, (string) $response->getContent());
    }

    /**
     * #71 Done when: a package change in the back office reaches the cached profile. The card
     * "Paket" and the CRM deal both dispatch ChangeVenuePackage, whose close() purges.
     */
    public function test_a_package_change_replaces_the_cached_profile(): void
    {
        $this->dispatch(new ChangeVenuePackage($this->number, Package::Free, Award::BeliebteLocation));
        $this->assertTrace('miss/store', $this->get(self::DETAIL), self::DETAIL);
        $cached = $this->get(self::DETAIL);
        $this->assertTrace('fresh', $cached, self::DETAIL);
        self::assertStringNotContainsString(self::WEBSITE, (string) $cached->getContent());

        $this->dispatch(new ChangeVenuePackage($this->number, Package::Standard, Award::BeliebteLocation));

        $response = $this->get(self::DETAIL);
        $this->assertTrace('miss/store', $response, self::DETAIL);
        self::assertStringContainsString('href="'.self::WEBSITE.'"', (string) $response->getContent());
    }

    public function test_a_listings_purge_alone_invalidates_the_store(): void
    {
        $this->get(self::DETAIL);
        $this->assertTrace('fresh', $this->get(self::DETAIL), self::DETAIL);

        $this->dispatch(new PurgeListingsCache());

        $this->assertTrace('miss/store', $this->get(self::DETAIL), self::DETAIL);
    }

    public function test_a_venue_purge_alone_invalidates_the_store(): void
    {
        $this->get(self::DETAIL);
        $this->assertTrace('fresh', $this->get(self::DETAIL), self::DETAIL);

        $this->dispatch(new PurgeVenueCache($this->number));

        $this->assertTrace('miss/store', $this->get(self::DETAIL), self::DETAIL);
    }

    public function test_an_unpublished_venue_stops_answering_from_the_cache(): void
    {
        self::assertSame(Response::HTTP_OK, $this->get(self::DETAIL)->getStatusCode());
        $this->assertTrace('fresh', $this->get(self::DETAIL), self::DETAIL);

        $this->dispatch(new UnpublishVenue($this->number));

        $response = $this->get(self::DETAIL);
        self::assertSame(Response::HTTP_GONE, $response->getStatusCode());
        $this->assertTrace('miss/store', $response, self::DETAIL);
    }

    /**
     * DeleteVenue sends only PurgeListingsCache: the one handler that relies on the listings
     * purge also reaching a detail page.
     */
    public function test_a_deleted_venue_stops_answering_from_the_cache(): void
    {
        $this->dispatch(new UnpublishVenue($this->number));
        self::assertSame(Response::HTTP_GONE, $this->get(self::DETAIL)->getStatusCode());
        $this->assertTrace('fresh', $this->get(self::DETAIL), self::DETAIL);

        $this->dispatch(new DeleteVenue($this->number, 'Zunftsaal'));

        $response = $this->get(self::DETAIL);
        self::assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode());
        $this->assertTrace('miss/store', $response, self::DETAIL);
    }

    public function test_a_purge_removes_the_metadata_and_keeps_the_bodies(): void
    {
        $this->get(self::DETAIL);
        $shareDirectory = self::getContainer()->getParameter('kernel.share_dir');
        self::assertIsString($shareDirectory);
        $directory = $shareDirectory.'/http_cache';
        self::assertDirectoryExists($directory.'/md');
        self::assertDirectoryExists($directory.'/en');

        $this->dispatch(new PurgeListingsCache());

        self::assertDirectoryDoesNotExist($directory.'/md');
        self::assertDirectoryExists($directory.'/en');
    }

    /**
     * @param list<string> $keys
     */
    private function contentVersion(array $keys): string
    {
        /** @var list<array{key: string, locale: string, updated_at: string, body_markdown: string}> $rows */
        $rows = $this->connection->fetchAllAssociative(
            'SELECT key, locale, updated_at, body_markdown FROM content_blocks WHERE key IN (?)',
            [$keys],
            [ArrayParameterType::STRING],
        );

        return ContentVersion::of($rows);
    }

    private function get(string $path): Response
    {
        return $this->through(Request::create($path));
    }

    private function assertTrace(string $expected, Response $response, string $page): void
    {
        self::assertSame($expected, $response->headers->get('X-Symfony-Cache'), $page);
    }
}
