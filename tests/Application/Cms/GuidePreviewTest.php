<?php

declare(strict_types=1);

namespace App\Tests\Application\Cms;

use App\Admin\ValueObject\AdminRole;
use App\Factory\VenueFactory;
use App\Factory\VenueTermFactory;
use App\Factory\VenueTranslationFactory;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Admin\AdminSession;
use App\Venues\ValueObject\TermGroup;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;

/**
 * «Vorschau» of a saved guide (issue #36): the public page with the banner, for a draft and a
 * scheduled guide, which guests still do not see.
 */
final class GuidePreviewTest extends WebTestCase
{
    use AdminSession;
    use Factories;
    use ImportsTownDataset;

    private const string UNKNOWN = '/admin/ratgeber/01890000-0000-7000-8000-000000000000/vorschau';

    public function test_a_draft_previews_with_the_banner_its_venues_and_todays_date(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = VenueFactory::createOne(['name' => 'Waldhaus']);
        VenueTranslationFactory::createOne(['venue' => $venue]);
        VenueTermFactory::new()->term(TermGroup::Ceremony, 'free_ceremony')->create(['venue' => $venue]);
        $editor = $this->createGuide('');

        $crawler = $this->client->request('GET', $editor.'/vorschau');

        self::assertResponseIsSuccessful();
        self::assertSame('Vorschau: Freie Trauung in der Schweiz', $crawler->filter('title')->text());
        self::assertStringContainsString('Gäste sehen ihn erst ab dem Publikationsdatum.', $crawler->filter('.preview-banner')->text());
        self::assertSame($editor, $crawler->filter('.preview-banner a')->attr('href'));
        self::assertSame('Was ist eine freie Trauung?', $crawler->filter('main article.guide__body h2')->text());
        self::assertCount(1, $crawler->filter('.guide__venues article.card'));
        self::assertSame(self::day('today'), $crawler->filter('.guide-hero__byline time')->attr('datetime'));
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
        $this->client->request('GET', '/ratgeber/freie-trauung');
        self::assertResponseStatusCodeSame(404);
    }

    public function test_a_scheduled_guide_previews_with_its_own_date(): void
    {
        $this->logInAs(AdminRole::Editor);
        $editor = $this->createGuide(self::day('tomorrow'));

        $crawler = $this->client->request('GET', $editor.'/vorschau');

        self::assertResponseIsSuccessful();
        self::assertSame(self::day('tomorrow'), $crawler->filter('.guide-hero__byline time')->attr('datetime'));
        $this->client->request('GET', '/ratgeber/freie-trauung');
        self::assertResponseStatusCodeSame(404);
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

    /**
     * Creates an author and a guide through the forms and answers the guide's editor address.
     *
     * @param string $publishedOn `Y-m-d`, empty for a draft
     */
    private function createGuide(string $publishedOn): string
    {
        $form = $this->client->request('GET', '/admin/ratgeber/autoren/neu')->filter('form#author-form')->form();
        $this->client->submit($form, ['author[name]' => 'Anna Muster', 'author[slug]' => 'anna-muster']);
        self::assertResponseStatusCodeSame(303);
        $author = substr((string) $this->client->getResponse()->headers->get('Location'), \strlen('/admin/ratgeber/autoren/'));

        $form = $this->client->request('GET', '/admin/ratgeber/neu')->filter('form#guide-form')->form();
        $this->client->submit($form, [
            'guide[h1]' => 'Freie Trauung in der Schweiz',
            'guide[slug]' => 'freie-trauung',
            'guide[body]' => "## Was ist eine freie Trauung?\n\nEine Zeremonie ohne Standesamt.",
            'guide[criteria]' => 'https://hochzeitslocation.ch/locations?ceremony%5B%5D=free_ceremony',
            'guide[authorId]' => $author,
            'guide[publishedOn]' => $publishedOn,
        ]);
        self::assertResponseStatusCodeSame(303);

        return (string) $this->client->getResponse()->headers->get('Location');
    }

    private static function day(string $modify): string
    {
        return (new \DateTimeImmutable($modify, new \DateTimeZone('Europe/Zurich')))->format('Y-m-d');
    }
}
