<?php

declare(strict_types=1);

namespace App\Tests\Application\Portal;

use App\Factory\PortalVenueAccessFactory;
use App\Factory\SubmissionFactory;
use App\Factory\VenueFactory;
use App\Factory\VenuePhotoFactory;
use App\Factory\VenueTranslationFactory;
use App\Portal\Event\LocationSubmitted;
use App\Tests\Support\Portal\PortalSession;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\Package;
use App\Venues\ValueObject\VenueStatus;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mime\Email;
use Zenstruck\Foundry\Test\Factories;

/**
 * The Übersicht as the order of a paid package (#131): what it costs stands on the page, and nothing is ordered at
 * another price.
 */
final class EntryOrderTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use PortalSession {
        setUp as private startPortalSession;
    }

    private const string ORDER = 'Kostenpflichtig bestellen und einreichen';
    private const array BILLING = [
        'entry[billing][company]' => 'Seehaus AG',
        'entry[billing][street]' => 'Seestrasse 1',
        'entry[billing][postcode]' => '8706',
        'entry[billing][town]' => 'Meilen',
    ];

    /** @var list<LocationSubmitted> */
    private array $events = [];

    protected function setUp(): void
    {
        // The last evening of the founding offer in Zurich.
        self::mockTime('2027-06-30 21:30:00 UTC');
        $this->startPortalSession();

        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->addListener(LocationSubmitted::class, function (LocationSubmitted $event): void {
            $this->events[] = $event;
        });
    }

    public function test_the_page_says_what_is_ordered(): void
    {
        $page = $this->open($this->entry(Package::Premium));

        $order = $page->filter('.entry-order')->text();
        self::assertStringContainsString('Premium, CHF 325 im ersten Jahr, zzgl. MWST', $order);
        self::assertStringContainsString('Ab dem zweiten Jahr kostet es CHF 650 pro Jahr, zzgl. MWST.', $order);
        self::assertStringContainsString('12 Monate und verlängert sich danach automatisch', $order);
        self::assertStringContainsString('bis 30 Tage vor dem Ende', $order);
        self::assertSame(self::ORDER, $page->filter('button.entry__next')->text());
    }

    public function test_an_order_is_stored_mailed_and_published_at_the_price_of_the_page(): void
    {
        $venue = $this->entry(Package::Premium);

        $this->order($this->open($venue));

        self::assertResponseRedirects($this->url($venue), Response::HTTP_SEE_OTHER);
        self::assertSame('submitted', $this->submissionStatus($venue));
        self::assertSame(
            ['legal_name' => 'Seehaus AG', 'billing_address' => 'Seestrasse 1, 8706 Meilen'],
            $this->connection->fetchAssociative('SELECT legal_name, billing_address FROM venues WHERE id = ?', [$venue->id()]),
        );
        self::assertCount(1, $this->events);
        self::assertSame([$venue->id(), Package::Premium, 32500], [$this->events[0]->venueId, $this->events[0]->package, $this->events[0]->amountRappen]);
        self::assertEmailCount(2);
        foreach (self::getMailerMessages() as $mail) {
            self::assertInstanceOf(Email::class, $mail);
            self::assertEmailHtmlBodyContains($mail, 'Premium, CHF 325 im ersten Jahr');
        }

        $page = $this->client->followRedirect();
        self::assertStringContainsString('Premium, CHF 325 im ersten Jahr', $page->filter('.entry-order')->text());
        self::assertCount(0, $page->filter('form[name="entry"]'));
    }

    public function test_an_order_without_a_postcode_is_refused_and_keeps_the_input(): void
    {
        $venue = $this->entry(Package::Standard);

        $page = $this->order($this->open($venue), ['entry[billing][postcode]' => '']);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame('true', $page->filter('input[name="entry[billing][postcode]"]')->attr('aria-invalid'));
        self::assertSame('Seehaus AG', $page->filter('input[name="entry[billing][company]"]')->attr('value'));
        self::assertStringContainsString('Bitte prüfe die markierten Felder.', $page->filter('.form-error[role="alert"]')->text());
        $this->assertNothingWasOrdered($venue);
    }

    public function test_an_order_after_the_offer_ended_shows_the_new_price_first(): void
    {
        $venue = $this->entry(Package::Premium);
        $page = $this->open($venue);
        self::mockTime('2027-06-30 22:30:00 UTC');

        $page = $this->order($page);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertStringContainsString('Der Preis oder das Paket hat sich geändert.', $page->filter('.form-error')->text());
        self::assertStringContainsString('Premium, CHF 650 pro Jahr, zzgl. MWST', $page->filter('.entry-order')->text());
        self::assertStringNotContainsString('Ab dem zweiten Jahr', $page->filter('.entry-order')->text());
        $this->assertNothingWasOrdered($venue);

        $this->order($page);

        self::assertResponseRedirects($this->url($venue), Response::HTTP_SEE_OTHER);
        self::assertSame([65000], array_column($this->events, 'amountRappen'));
    }

    public function test_a_package_chosen_in_a_second_tab_is_not_ordered_unseen(): void
    {
        $venue = $this->entry(null);
        $gratis = $this->open($venue);
        $this->wish($venue, 'standard');

        $paid = $this->client->submit($gratis->filter('form[name="entry"]')->form(), ['entry[rights]' => '1']);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame(self::ORDER, $paid->filter('button.entry__next')->text());
        $this->assertNothingWasOrdered($venue);

        $this->wish($venue, null);
        $page = $this->order($paid);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertCount(0, $page->filter('.entry-order'));
        $this->assertNothingWasOrdered($venue);
    }

    public function test_an_entry_sent_back_is_ordered_at_the_price_of_its_first_day(): void
    {
        self::mockTime('2027-08-01 10:00:00 UTC');
        $venue = $this->entry(Package::Standard);
        $this->connection->executeStatement("UPDATE portal_submissions SET status = 'rejected', first_submitted_at = '2027-06-01 10:00:00+00' WHERE venue_id = ?", [$venue->id()]);

        $this->order($this->open($venue));

        self::assertResponseRedirects($this->url($venue), Response::HTTP_SEE_OTHER);
        self::assertSame([12500], array_column($this->events, 'amountRappen'));
    }

    /**
     * A package asked for before this screen (#131) is no order while it waits, and can be ordered once it is sent back.
     */
    public function test_an_older_wish_in_review_shows_no_order_until_it_is_sent_back(): void
    {
        self::mockTime('2027-08-01 10:00:00 UTC');
        $venue = $this->entry(Package::Standard);
        $this->connection->executeStatement("UPDATE portal_submissions SET status = 'submitted', first_submitted_at = NULL WHERE venue_id = ?", [$venue->id()]);
        self::assertCount(0, $this->open($venue)->filter('.entry-order'));

        $this->connection->executeStatement("UPDATE portal_submissions SET status = 'rejected' WHERE venue_id = ?", [$venue->id()]);
        $this->order($this->open($venue));

        self::assertSame([25000], array_column($this->events, 'amountRappen'));
    }

    public function test_gratis_has_no_order_and_its_mails_name_no_price(): void
    {
        $venue = $this->entry(null);
        $page = $this->open($venue);
        self::assertCount(0, $page->filter('.entry-order'));
        self::assertSame('Veröffentlichen', $page->filter('button.entry__next')->text());

        $this->client->submit($page->filter('form[name="entry"]')->form(), ['entry[rights]' => '1']);

        self::assertResponseRedirects($this->url($venue), Response::HTTP_SEE_OTHER);
        self::assertCount(1, $this->events);
        self::assertSame([null, null], [$this->events[0]->package, $this->events[0]->amountRappen]);
        self::assertEmailCount(2);
        foreach (self::getMailerMessages() as $mail) {
            self::assertInstanceOf(Email::class, $mail);
            self::assertEmailHtmlBodyNotContains($mail, 'CHF');
        }
    }

    /**
     * A draft that can be submitted, with the given wish.
     */
    private function entry(?Package $wish): Venue
    {
        $manager = $this->logInAsManager();
        $venue = VenueFactory::new()->mainKind()->withoutLocation()->create(['status' => VenueStatus::Unpublished]);
        VenueTranslationFactory::createOne(['venue' => $venue, 'summary' => 'Ein Haus am See.']);
        VenuePhotoFactory::createOne(['venue' => $venue]);
        $this->connection->executeStatement("UPDATE venues SET inquiry_email = 'info@seehaus.example' WHERE id = ?", [$venue->id()]);
        PortalVenueAccessFactory::new()->active()->create(['user' => $manager, 'venue' => $venue]);
        $submission = SubmissionFactory::createOne(['venue' => $venue]);
        $submission->rememberPackage($wish);
        $this->portalEntityManager()->flush();

        return $venue;
    }

    /**
     * What the other tab's screen «Paket» stores.
     */
    private function wish(Venue $venue, ?string $package): void
    {
        $this->connection->executeStatement('UPDATE portal_submissions SET requested_package = ? WHERE venue_id = ?', [$package, $venue->id()]);
    }

    /**
     * @param array<string, string> $fields
     */
    private function order(Crawler $page, array $fields = []): Crawler
    {
        return $this->client->submit($page->filter('form[name="entry"]')->form(), $fields + self::BILLING + ['entry[rights]' => '1']);
    }

    private function assertNothingWasOrdered(Venue $venue): void
    {
        self::assertSame('draft', $this->submissionStatus($venue));
        self::assertSame([], $this->events);
        self::assertEmailCount(0);
        self::assertNull($this->connection->fetchOne('SELECT billing_address FROM venues WHERE id = ?', [$venue->id()]));
    }

    private function submissionStatus(Venue $venue): mixed
    {
        return $this->connection->fetchOne('SELECT status FROM portal_submissions WHERE venue_id = ?', [$venue->id()]);
    }

    private function open(Venue $venue): Crawler
    {
        $page = $this->client->request('GET', $this->url($venue));
        self::assertResponseIsSuccessful();

        return $page;
    }

    private function url(Venue $venue): string
    {
        return '/konto/locations/'.$venue->number().'/eintragen/uebersicht';
    }
}
