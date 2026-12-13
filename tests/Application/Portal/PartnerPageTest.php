<?php

declare(strict_types=1);

namespace App\Tests\Application\Portal;

use App\Portal\Command\ApprovePartnerSubmission;
use App\Shared\Uid\EntityId;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * `/partner` (#84, R-51): an approval puts a partner on the page with logo, name and link; nothing appears there
 * without one; the groups run locations first, then the services in PartnerCategory order; an empty state; the
 * footer link. The page answers 200 (Redirect-Map row 15, `/partner → /`, does not apply).
 */
final class PartnerPageTest extends WebTestCase
{
    private KernelBrowser $client;
    private Connection $connection;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $this->connection = $em->getConnection();
        $this->connection->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->connection->rollBack();
        parent::tearDown();
    }

    public function test_an_approval_puts_the_partner_on_the_page_with_logo_name_and_link(): void
    {
        $id = $this->insert(['name' => 'Studio Licht', 'website' => 'https://studio-licht.ch', 'category' => 'fotograf', 'status' => 'submitted', 'logo' => self::logo(['avif', 'webp', 'jpg'])]);

        self::assertSame(0, $this->page()->filter('.partner-card')->count());

        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);
        $bus->dispatch(new ApprovePartnerSubmission($id));

        $card = $this->page()->filter('.partner-card');
        self::assertCount(1, $card);
        $link = $card->filter('.partner-card__name a');
        self::assertSame('Studio Licht', trim($link->text()));
        self::assertSame('https://studio-licht.ch', $link->attr('href'));
        self::assertNull($link->attr('rel'));
        self::assertSame(['image/avif', 'image/webp'], $card->filter('picture source')->each(static fn (Crawler $source): ?string => $source->attr('type')));
        self::assertSame('/media/partners/'.$id.'-360.avif', $card->filter('picture source')->first()->attr('srcset'));
        $img = $card->filter('picture img');
        self::assertSame('/media/partners/'.$id.'-360.jpg', $img->attr('src'));
        self::assertSame(['360', '180'], [$img->attr('width'), $img->attr('height')]);
        self::assertSame('Logo von Studio Licht', $img->attr('alt'));
        self::assertSame('Ganze Schweiz', trim($card->filter('.partner-card__meta')->text()));
    }

    public function test_submitted_and_rejected_partners_never_appear(): void
    {
        $this->insert(['name' => 'Noch Eingereicht', 'status' => 'submitted']);
        $this->insert(['name' => 'Schon Abgelehnt', 'status' => 'rejected']);
        $this->insert(['name' => 'Freigegeben']);

        $page = $this->page();
        $content = (string) $this->client->getResponse()->getContent();

        self::assertSame(['Freigegeben'], $page->filter('.partner-card__name')->each(static fn (Crawler $name): string => trim($name->text())));
        self::assertStringNotContainsString('Noch Eingereicht', $content);
        self::assertStringNotContainsString('Schon Abgelehnt', $content);
    }

    public function test_locations_come_first_then_the_services_in_category_order_each_by_name(): void
    {
        $this->insert(['name' => 'Zauberblume', 'category' => 'floristik']);
        $this->insert(['name' => 'Studio B', 'category' => 'fotograf']);
        $this->insert(['name' => 'Studio A', 'category' => 'fotograf']);
        $this->insert(['name' => 'Schloss Muster', 'category' => 'location', 'venue_kind' => 'castle']);
        $this->insert(['name' => 'Tanzbar', 'category' => 'dj_musik']);

        $page = $this->page();

        self::assertSame(
            ['Locations', 'Fotografie', 'Floristik', 'DJ & Musik', 'Partner werden'],
            $page->filter('main h2')->each(static fn (Crawler $heading): string => trim($heading->text())),
        );
        self::assertSame(
            ['Schloss Muster', 'Studio A', 'Studio B', 'Zauberblume', 'Tanzbar'],
            $page->filter('.partner-card__name')->each(static fn (Crawler $name): string => trim($name->text())),
        );
        self::assertStringStartsWith('Schloss & Burg', trim($page->filter('.partner-card__meta')->first()->text()));
    }

    public function test_without_an_approved_partner_the_page_shows_the_empty_state_and_the_way_to_backlink(): void
    {
        $this->insert(['status' => 'submitted']);

        $page = $this->page();

        self::assertSame(0, $page->filter('.partner-card')->count());
        self::assertSame('Hier stehen bald unsere ersten Partner.', trim($page->filter('.partners__empty')->text()));
        self::assertSame('/backlink', $page->filter('a.partners__join')->attr('href'));
        self::assertSame('Unsere Partner | Hochzeitslocation', trim($page->filter('title')->text()));
        self::assertSame('http://localhost/partner', $page->filter('link[rel="canonical"]')->attr('href'));
    }

    public function test_the_footer_links_the_partner_page(): void
    {
        $this->client->request('GET', '/impressum');
        self::assertResponseIsSuccessful();

        $link = $this->client->getCrawler()->filter('.site-footer a[href="/partner"]');
        self::assertCount(1, $link);
        self::assertSame('Partner', trim($link->text()));
    }

    private function page(): Crawler
    {
        $crawler = $this->client->request('GET', '/partner');
        self::assertResponseStatusCodeSame(200);

        return $crawler;
    }

    /**
     * @param list<string> $formats
     */
    private static function logo(array $formats): string
    {
        return (string) json_encode(['width' => 400, 'height' => 200, 'dominantColor' => '#aabbcc', 'variants' => ['widths' => [360], 'formats' => $formats]]);
    }

    /**
     * An approved floristry partner unless `$values` says otherwise; only an approved one has a decision time.
     *
     * @param array<string, string> $values
     */
    private function insert(array $values = []): string
    {
        $id = EntityId::generate();
        $this->connection->insert('partner_submissions', $values + [
            'id' => $id,
            'name' => 'Blumen Muster',
            'website' => 'https://blumen-muster.ch',
            'email' => 'hallo@blumen-muster.ch',
            'category' => 'floristik',
            'logo' => self::logo(['jpg']),
            'logo_extension' => 'png',
            'status' => 'approved',
            'submitted_at' => '2026-11-30 10:00:00+00',
            'decided_at' => 'approved' === ($values['status'] ?? 'approved') ? '2026-12-01 10:00:00+00' : null,
        ]);

        return $id;
    }
}
