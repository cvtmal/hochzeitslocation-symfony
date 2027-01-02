<?php

declare(strict_types=1);

namespace App\Tests\Application\Portal;

use App\Factory\PortalVenueAccessFactory;
use App\Factory\VenueFactory;
use App\Portal\Command\CreateOwnLocation;
use App\Portal\Entity\PortalUser;
use App\Portal\Event\PackageRequested;
use App\Portal\Event\PackageWithdrawn;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Portal\PortalSession;
use App\Venues\ValueObject\Package;
use App\Venues\ValueObject\VenueKind;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Zenstruck\Foundry\Test\Factories;

/**
 * The screen «Paket» (#104, #131): a paid choice reaches the CRM once with its price, and the location keeps its package.
 */
final class EntryPackageTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ImportsTownDataset;
    use PortalSession {
        setUp as private startPortalSession;
    }

    private const string NEXT = 'Weiter';
    private const string AFTER = '2027-07-01 10:00:00 UTC';

    /** A day of the founding offer, which ends on 30 June 2027. */
    protected function setUp(): void
    {
        self::mockTime('2027-01-15 10:00:00 UTC');
        $this->startPortalSession();
    }

    public function test_nothing_is_ticked_at_first_and_a_choice_is_required(): void
    {
        $page = $this->open($this->location($this->logInAsManager()));
        self::assertCount(0, $page->filter('input[name="entry[package]"][checked]'));
        self::assertSame('Du bestellst erst, wenn du deinen Eintrag am Ende abschickst.', $page->filter('.entry__hint')->text());

        $page = $this->client->submit($page->selectButton(self::NEXT)->form());

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertNotSame('', $page->filter('fieldset.entry-tiles .field__error')->text());
    }

    public function test_the_package_of_the_sign_up_link_is_ticked(): void
    {
        $manager = $this->logInAsManager();
        $this->connection->executeStatement("UPDATE portal_users SET signup_package = 'standard' WHERE id = ?", [$manager->id()]);

        self::assertSame('standard', $this->ticked($this->open($this->location($manager))));
    }

    public function test_gratis_is_ticked_once_the_screen_was_answered(): void
    {
        $manager = $this->logInAsManager();
        $this->connection->executeStatement("UPDATE portal_users SET signup_package = 'standard' WHERE id = ?", [$manager->id()]);
        $url = $this->location($manager);

        $this->choose($this->open($url), 'free');

        self::assertSame('free', $this->ticked($this->open($url)));
    }

    public function test_premium_reaches_the_crm_without_a_mail_and_the_location_stays_gratis(): void
    {
        $manager = $this->logInAsManager();
        $page = $this->open($this->location($manager));
        $received = $this->listen();

        $this->choose($page, 'premium');

        self::assertResponseStatusCodeSame(Response::HTTP_SEE_OTHER);
        self::assertQueuedEmailCount(0);
        self::assertCount(1, $received->events);
        $event = $received->events[0];
        self::assertSame($this->connection->fetchOne('SELECT id FROM venues'), $event->venueId);
        self::assertSame([Package::Premium, 'Seehaus Meilen', $manager->email(), 32500], [$event->package, $event->location, $event->email, $event->amountRappen]);
        self::assertSame('free', $this->connection->fetchOne('SELECT package FROM venues'));
        self::assertSame('premium', $this->wish());
        self::assertSame('Gespeichert. Du bestellst erst, wenn du deinen Eintrag am Ende abschickst.', $this->client->followRedirect()->filter('.toast--success')->text());
    }

    public function test_after_the_founding_offer_the_event_names_the_full_price(): void
    {
        self::mockTime(self::AFTER);
        $page = $this->open($this->location($this->logInAsManager()));
        self::assertStringNotContainsString('Im ersten Jahr', $page->filter('.entry-packages')->text());
        $received = $this->listen();

        $this->choose($page, 'premium');

        self::assertSame([65000], array_column($received->events, 'amountRappen'));
    }

    public function test_an_entry_sent_back_keeps_the_price_of_its_first_day(): void
    {
        self::mockTime(self::AFTER);
        $url = $this->location($this->logInAsManager());
        $this->connection->executeStatement("UPDATE portal_submissions SET status = 'rejected', first_submitted_at = '2027-06-01 10:00:00+00'");
        $page = $this->open($url);
        self::assertStringContainsString('Im ersten Jahr CHF 325', $page->filter('.entry-packages')->text());
        $received = $this->listen();

        $this->choose($page, 'premium');

        self::assertSame([32500], array_column($received->events, 'amountRappen'));
    }

    public function test_the_package_is_fixed_during_the_review(): void
    {
        $url = $this->location($this->logInAsManager());
        $this->choose($this->open($url), 'standard');
        $this->connection->executeStatement("UPDATE portal_submissions SET status = 'submitted', first_submitted_at = '2027-01-15 10:00:00+00'");
        $page = $this->open($url);
        self::assertSame('Du hast Standard bestellt.', $page->filter('.entry-packages__requested')->text());
        $received = $this->listen();

        foreach (['premium', 'free'] as $other) {
            $refused = $this->choose($page, $other);
            self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
            self::assertStringContainsString('Wir prüfen deinen Eintrag gerade.', $refused->filter('.entry__column .form-error')->text());
        }
        self::assertSame('standard', $this->wish());

        $this->choose($page, 'standard');

        self::assertResponseStatusCodeSame(Response::HTTP_SEE_OTHER);
        self::assertCount(0, $received->events);
        self::assertCount(0, $received->withdrawn);
    }

    public function test_a_package_of_before_the_order_screen_is_not_called_ordered(): void
    {
        $url = $this->location($this->logInAsManager());
        $this->choose($this->open($url), 'standard');
        $this->connection->executeStatement("UPDATE portal_submissions SET status = 'submitted', first_submitted_at = NULL");

        self::assertSame('Du hast Standard gewählt, aber noch nicht bestellt.', $this->open($url)->filter('.entry-packages__requested')->text());
    }

    public function test_the_same_package_again_sends_nothing(): void
    {
        $url = $this->location($this->logInAsManager());
        $this->choose($this->open($url), 'premium');
        $page = $this->open($url);
        self::assertSame('premium', $this->ticked($page));
        self::assertSame('Du hast Premium gewählt, aber noch nicht bestellt.', $page->filter('.entry-packages__requested')->text());
        $received = $this->listen();

        $this->choose($page, 'premium');

        self::assertResponseStatusCodeSame(Response::HTTP_SEE_OTHER);
        self::assertCount(0, $received->events);
        self::assertSame('premium', $this->wish());
    }

    public function test_another_paid_package_sends_another_request(): void
    {
        $url = $this->location($this->logInAsManager());
        $this->choose($this->open($url), 'premium');
        $page = $this->open($url);
        $received = $this->listen();

        $this->choose($page, 'standard');

        self::assertSame([Package::Standard], array_column($received->events, 'package'));
        self::assertSame('standard', $this->wish());
    }

    public function test_back_to_gratis_clears_the_wish_and_says_so_once(): void
    {
        $url = $this->location($this->logInAsManager());
        $received = $this->listen();
        foreach (['standard', 'premium', 'free', 'free'] as $package) {
            $this->choose($this->open($url), $package);
            self::assertResponseStatusCodeSame(Response::HTTP_SEE_OTHER);
        }

        self::assertSame([Package::Standard, Package::Premium], array_column($received->events, 'package'));
        self::assertSame([$this->connection->fetchOne('SELECT id FROM venues')], array_column($received->withdrawn, 'venueId'));
        self::assertNull($this->wish());
    }

    public function test_the_sixth_request_in_an_hour_is_refused(): void
    {
        $manager = $this->logInAsManager();
        $page = $this->open($this->location($manager));
        $limiter = self::getContainer()->get('limiter.portal_package_request');
        self::assertInstanceOf(RateLimiterFactoryInterface::class, $limiter);
        $limiter->create($manager->id())->consume(5);
        $received = $this->listen();

        $this->choose($page, 'premium');

        self::assertResponseStatusCodeSame(Response::HTTP_TOO_MANY_REQUESTS);
        self::assertCount(0, $received->events);
        self::assertNull($this->wish());
    }

    public function test_a_claimed_location_sends_the_request_and_gets_no_row(): void
    {
        $manager = $this->logInAsManager();
        $venue = VenueFactory::new()->withoutLocation()->create();
        $this->connection->executeStatement("UPDATE venues SET status = 'unpublished' WHERE id = ?", [$venue->id()]);
        PortalVenueAccessFactory::new()->active()->create(['user' => $manager, 'venue' => $venue]);
        $page = $this->open('/konto/locations/'.$venue->number().'/eintragen/paket');
        $received = $this->listen();

        $this->choose($page, 'standard');

        self::assertResponseStatusCodeSame(Response::HTTP_SEE_OTHER);
        self::assertSame([[$venue->id(), 12500]], array_map(static fn (PackageRequested $event): array => [$event->venueId, $event->amountRappen], $received->events));
        self::assertStringContainsString('Unser Team meldet sich bei dir', $this->client->followRedirect()->filter('.toast--success')->text());
        self::assertSame(0, $this->connection->fetchOne('SELECT COUNT(*) FROM portal_submissions'));
    }

    public function test_the_services_are_those_of_the_price_page(): void
    {
        $url = $this->location($this->logInAsManager());
        $items = static fn (Crawler $list): array => $list->filter('li')->each(static fn (Crawler $item): string => $item->text());

        $offered = $this->open('/fuer-locations')->filter('.offer-card__contents')->each($items);

        self::assertCount(3, $offered);
        self::assertNotContains([], $offered);
        self::assertSame($offered, $this->open($url)->filter('.entry-package__contents')->each($items));
    }

    public function test_leaving_remembers_the_screen(): void
    {
        $this->choose($this->open($this->location($this->logInAsManager())), 'free', 'Speichern & beenden');

        self::assertResponseRedirects('/konto', Response::HTTP_SEE_OTHER);
        self::assertSame('paket', $this->connection->fetchOne('SELECT current_screen FROM portal_submissions'));
    }

    private function choose(Crawler $page, string $package, string $button = self::NEXT): Crawler
    {
        return $this->client->submit($page->selectButton($button)->form(['entry[package]' => $package]));
    }

    private function ticked(Crawler $page): ?string
    {
        return $page->filter('input[name="entry[package]"][checked]')->attr('value');
    }

    private function wish(): ?string
    {
        $package = $this->connection->fetchOne('SELECT requested_package FROM portal_submissions');

        return \is_string($package) ? $package : null;
    }

    private function dispatcher(): EventDispatcherInterface
    {
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);

        return $dispatcher;
    }

    /**
     * @return object{events: list<PackageRequested>, withdrawn: list<PackageWithdrawn>}
     */
    private function listen(): object
    {
        $received = new class {
            /** @var list<PackageRequested> */
            public array $events = [];
            /** @var list<PackageWithdrawn> */
            public array $withdrawn = [];
        };
        $this->dispatcher()->addListener(PackageRequested::class, static function (PackageRequested $event) use ($received): void {
            $received->events[] = $event;
        });
        $this->dispatcher()->addListener(PackageWithdrawn::class, static function (PackageWithdrawn $event) use ($received): void {
            $received->withdrawn[] = $event;
        });

        return $received;
    }

    /**
     * What chapter 1 leaves behind.
     *
     * @return string the screen's address
     */
    private function location(PortalUser $manager): string
    {
        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);
        $number = $bus->dispatch(new CreateOwnLocation(
            $manager->id(),
            'Seehaus Meilen',
            120,
            '8706 Meilen',
            street: 'Seestrasse 1',
            mainKind: VenueKind::Villa,
            setting: 'lake',
            capacityMin: 20,
            capacityIdealMin: 60,
            capacityIdealMax: 100,
            usage: 'exclusive',
        ))->last(HandledStamp::class)?->getResult();
        self::assertIsInt($number);

        return '/konto/locations/'.$number.'/eintragen/paket';
    }

    private function open(string $url): Crawler
    {
        $page = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful($url);

        return $page;
    }
}
