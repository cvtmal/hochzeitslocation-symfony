<?php

declare(strict_types=1);

namespace App\Tests\Application\Cms;

use App\Admin\ValueObject\AdminRole;
use App\Factory\VenueFactory;
use App\Factory\VenueTranslationFactory;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Admin\AdminSession;
use App\Tests\Support\Search\ExpertReports;
use App\Venues\Entity\Venue;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;

/**
 * «Vorschau» of a saved Erfahrungsbericht (issue #36): the public page with the banner for a
 * draft, which guests still do not see.
 */
final class ExpertReportPreviewTest extends WebTestCase
{
    use AdminSession;
    use Factories;
    use ImportsTownDataset;

    private const string UNKNOWN = '/admin/profi-empfehlungen/01890000-0000-7000-8000-000000000000/vorschau';

    public function test_a_draft_previews_with_the_banner_the_venue_card_and_todays_date(): void
    {
        $this->logInAs(AdminRole::Editor);
        $editor = $this->draftAbout($this->venue());

        $crawler = $this->client->request('GET', $editor.'/vorschau');

        self::assertResponseIsSuccessful();
        self::assertSame('Vorschau: bericht', $crawler->filter('title')->text());
        self::assertStringContainsString('So sieht der Erfahrungsbericht aus.', $crawler->filter('.preview-banner')->text());
        self::assertSame($editor, $crawler->filter('.preview-banner a')->attr('href'));
        self::assertCount(1, $crawler->filter('.expert-report__venue article.card'));
        self::assertSame(ExpertReports::day(), $crawler->filter('.guide-hero__byline time')->attr('datetime'));
        // Nothing for search engines or social previews.
        self::assertSelectorNotExists('link[rel="canonical"]');
        self::assertSelectorNotExists('link[rel="alternate"]');
        self::assertSelectorNotExists('script[type="application/ld+json"]');
        self::assertSelectorNotExists('meta[property^="og:"]');
        self::assertSame('noindex, nofollow', $crawler->filter('meta[name="robots"]')->attr('content'));
        self::assertResponseHeaderSame('X-Robots-Tag', 'noindex, nofollow');
        $cacheControl = (string) $this->client->getResponse()->headers->get('Cache-Control');
        self::assertStringContainsString('no-store', $cacheControl);
        self::assertStringContainsString('private', $cacheControl);
        // Guests still do not see it.
        $this->client->request('GET', '/profi-empfehlungen/bericht');
        self::assertResponseStatusCodeSame(404);
    }

    public function test_a_report_about_an_unpublished_venue_previews_without_its_card(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = $this->venue();
        $this->connection->executeStatement("UPDATE venues SET status = 'unpublished' WHERE id = ?", [$venue->id()]);

        $this->client->request('GET', $this->draftAbout($venue).'/vorschau');

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('.expert-report__venue');
    }

    public function test_anonymous_is_sent_to_the_login(): void
    {
        $this->client->request('GET', self::UNKNOWN);

        self::assertResponseRedirects('/admin/login');
    }

    public function test_an_unknown_id_is_a_404(): void
    {
        $this->logInAs(AdminRole::Editor);

        $this->client->request('GET', self::UNKNOWN);

        self::assertResponseStatusCodeSame(404);
    }

    private function venue(): Venue
    {
        $venue = VenueFactory::createOne(['name' => 'Moschti Stäfa']);
        VenueTranslationFactory::createOne(['venue' => $venue]);

        return $venue;
    }

    /**
     * Stores a draft with the slug `bericht` and answers its editor address.
     */
    private function draftAbout(Venue $venue): string
    {
        ExpertReports::insert($this->connection, $venue, null);
        $id = $this->connection->fetchOne("SELECT id FROM expert_reports WHERE slug = 'bericht'");
        self::assertIsString($id);

        return '/admin/profi-empfehlungen/'.$id;
    }
}
