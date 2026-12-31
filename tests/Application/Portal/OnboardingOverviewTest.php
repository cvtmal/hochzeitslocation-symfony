<?php

declare(strict_types=1);

namespace App\Tests\Application\Portal;

use App\Factory\PortalVenueAccessFactory;
use App\Factory\SubmissionFactory;
use App\Factory\VenueFactory;
use App\Portal\Entity\EntryDraft;
use App\Portal\Entity\PortalUser;
use App\Portal\ValueObject\EntryScreen;
use App\Tests\Application\Crm\CountsQueries;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Portal\PortalSession;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\VenueStatus;
use Doctrine\Bundle\DoctrineBundle\Middleware\BacktraceDebugDataHolder;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;

/**
 * Where a location's review shows on the account (#45): the way in, the overview rows, the location page's header.
 * An entry that is still a draft of the flow (#97) stands in the same list.
 */
final class OnboardingOverviewTest extends WebTestCase
{
    use CountsQueries;
    use Factories;
    use ImportsTownDataset;
    use PortalSession;

    public function test_a_manager_without_any_row_lands_on_the_entry_flow(): void
    {
        $this->logInAsManager();

        $this->client->request('GET', '/konto');

        self::assertResponseRedirects('/konto/eintragen');

        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Erzähl uns von deiner Location');
    }

    public function test_a_pending_manager_sees_the_overview(): void
    {
        PortalVenueAccessFactory::createOne(['user' => $this->logInAsManager()]);

        $this->client->request('GET', '/konto');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('.empty__text');
    }

    public function test_the_overview_links_to_a_new_location(): void
    {
        PortalVenueAccessFactory::createOne(['user' => $this->logInAsManager()]);

        $crawler = $this->client->request('GET', '/konto');

        self::assertSame('Neue Location', $crawler->filter('a[href="/konto/eintragen"]')->text());
    }

    public function test_a_draft_offers_weiter_eintragen(): void
    {
        $venue = $this->managed($this->logInAsManager());
        SubmissionFactory::createOne(['venue' => $venue]);

        $row = $this->client->request('GET', '/konto')->filter('.venue-widget__row');

        self::assertSame('Weiter eintragen', $row->filter('a[href="'.$this->entry($venue).'"]')->text());
        self::assertNotContains('Abgelehnt', $this->pills($row));
        self::assertNotContains('Wird geprüft', $this->pills($row));
    }

    public function test_drafts_of_the_flow_stand_first_and_open_their_screen(): void
    {
        $manager = $this->logInAsManager();
        $this->managed($manager);
        $manager = $this->portalEntityManager()->getReference(PortalUser::class, $manager->id()) ?? self::fail('The manager exists.');
        $named = new EntryDraft($manager, new \DateTimeImmutable());
        $named->save(['name' => 'Seehaus Meilen'], EntryScreen::Guests, new \DateTimeImmutable());
        $this->portalEntityManager()->persist($named);
        $this->portalEntityManager()->flush();

        $rows = $this->client->request('GET', '/konto')->filter('.venue-widget__row');

        self::assertCount(2, $rows);
        self::assertSame('Seehaus Meilen', $rows->first()->filter('.venue-widget__name')->text());
        self::assertSame('/konto/eintragen/'.$named->id().'/gaeste', $rows->first()->selectLink('Weiter eintragen')->attr('href'));
    }

    public function test_a_submitted_location_says_wird_geprueft(): void
    {
        $venue = $this->managed($this->logInAsManager());
        SubmissionFactory::new()->submitted()->create(['venue' => $venue]);

        $row = $this->client->request('GET', '/konto')->filter('.venue-widget__row');

        self::assertContains('Wird geprüft', $this->pills($row));
        self::assertCount(0, $row->filter('a[href="'.$this->entry($venue).'"]'));
    }

    public function test_a_rejected_location_offers_weiter_eintragen(): void
    {
        $venue = $this->managed($this->logInAsManager());
        SubmissionFactory::new()->rejected()->create(['venue' => $venue]);

        $row = $this->client->request('GET', '/konto')->filter('.venue-widget__row');

        self::assertContains('Abgelehnt', $this->pills($row));
        self::assertSame('Weiter eintragen', $row->filter('a[href="'.$this->entry($venue).'"]')->text());
    }

    public function test_a_published_location_shows_no_review_state(): void
    {
        $manager = $this->logInAsManager();
        SubmissionFactory::new()->accepted()->create(['venue' => $this->managed($manager, VenueStatus::Published)]);
        // Offline again after an accepted review: staff's old yes says nothing about the location today.
        SubmissionFactory::new()->accepted()->create(['venue' => $this->managed($manager)]);
        // Published with an open row: the row is ignored as long as the location is online.
        SubmissionFactory::new()->submitted()->create(['venue' => $this->managed($manager, VenueStatus::Published)]);

        $rows = $this->client->request('GET', '/konto')->filter('.venue-widget__row');

        self::assertCount(3, $rows);
        self::assertCount(0, $rows->filter('a[href$="/eintragen"]'));
        self::assertNotContains('Wird geprüft', $this->pills($rows));
        self::assertNotContains('Abgelehnt', $this->pills($rows));
    }

    public function test_the_statuses_add_one_statement(): void
    {
        $manager = $this->logInAsManager();
        SubmissionFactory::createOne(['venue' => $this->managed($manager)]);
        SubmissionFactory::new()->submitted()->create(['venue' => $this->managed($manager)]);

        $this->queriesOf('/konto');

        $holder = self::getContainer()->get('doctrine.debug_data_holder');
        self::assertInstanceOf(BacktraceDebugDataHolder::class, $holder);
        $reads = array_filter($holder->getData()['default'] ?? [], static fn (array $query): bool => str_contains((string) $query['sql'], 'portal_submissions'));
        self::assertCount(1, $reads);
    }

    public function test_the_header_of_a_draft_or_rejected_location_leads_back_into_the_entry(): void
    {
        $manager = $this->logInAsManager();
        $draft = $this->managed($manager);
        SubmissionFactory::createOne(['venue' => $draft]);
        $rejected = $this->managed($manager);
        SubmissionFactory::new()->rejected()->create(['venue' => $rejected]);

        foreach ([$draft, $rejected] as $venue) {
            $links = $this->client->request('GET', $this->location($venue))->filter('.record-header a[href*="/eintragen"]');

            self::assertCount(1, $links);
            self::assertSame(['Weiter eintragen', $this->entry($venue)], [$links->text(), $links->attr('href')]);
        }
    }

    public function test_an_offline_location_links_to_wieder_veroeffentlichen(): void
    {
        $venue = $this->managed($this->logInAsManager());
        SubmissionFactory::new()->accepted()->create(['venue' => $venue]);

        $crawler = $this->client->request('GET', $this->location($venue));

        self::assertSame('Wieder veröffentlichen', $crawler->filter('.record-header a[href="'.$this->entry($venue).'/uebersicht"]')->text());
        self::assertCount(0, $crawler->filter('.record-header a[href="'.$this->entry($venue).'"]'));
    }

    public function test_a_claimed_unpublished_location_links_to_it_too(): void
    {
        $venue = $this->managed($this->logInAsManager());

        foreach (['', '/fotos'] as $tab) {
            $crawler = $this->client->request('GET', $this->location($venue).$tab);

            self::assertSame('Wieder veröffentlichen', $crawler->filter('.record-header a[href="'.$this->entry($venue).'/uebersicht"]')->text());
        }
    }

    public function test_a_published_location_shows_neither(): void
    {
        $venue = $this->managed($this->logInAsManager(), VenueStatus::Published);
        SubmissionFactory::new()->accepted()->create(['venue' => $venue]);

        $crawler = $this->client->request('GET', $this->location($venue));

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('.record-header a[href*="/eintragen"]'));
        self::assertStringNotContainsString('Wird geprüft', $crawler->filter('.record-header')->text());
    }

    private function managed(PortalUser $manager, VenueStatus $status = VenueStatus::Unpublished): Venue
    {
        $venue = VenueFactory::createOne(['status' => $status]);
        PortalVenueAccessFactory::new()->active()->create(['user' => $manager, 'venue' => $venue]);

        return $venue;
    }

    private function location(Venue $venue): string
    {
        return '/konto/locations/'.$venue->number();
    }

    private function entry(Venue $venue): string
    {
        return $this->location($venue).'/eintragen';
    }

    /**
     * @return list<string>
     */
    private function pills(Crawler $rows): array
    {
        return $rows->filter('.pill')->each(static fn (Crawler $pill): string => $pill->text());
    }
}
