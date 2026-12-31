<?php

declare(strict_types=1);

namespace App\Tests\Application\Portal;

use App\Factory\PortalVenueAccessFactory;
use App\Factory\VenueFactory;
use App\Portal\Command\CreateOwnLocation;
use App\Portal\Entity\PortalUser;
use App\Portal\Event\PackageRequested;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Portal\PortalSession;
use App\Venues\ValueObject\Package;
use App\Venues\ValueObject\VenueKind;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\Event\MessageEvent;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Zenstruck\Foundry\Test\Factories;

/**
 * The screen «Paket» (#104): a paid choice sends one request, and the location keeps its package.
 */
final class EntryPackageTest extends WebTestCase
{
    use Factories;
    use ImportsTownDataset;
    use PortalSession;

    private const string NEXT = 'Weiter';

    public function test_premium_sends_one_notice_and_the_location_stays_gratis(): void
    {
        $manager = $this->logInAsManager();
        $page = $this->open($this->location($manager));
        self::assertSame('free', $page->filter('input[name="entry[package]"][checked]')->attr('value'));
        $received = $this->listen();

        $this->choose($page, 'premium');

        self::assertResponseStatusCodeSame(Response::HTTP_SEE_OTHER);
        self::assertQueuedEmailCount(1);
        self::assertCount(1, $received->events);
        $event = $received->events[0];
        self::assertSame($this->connection->fetchOne('SELECT id FROM venues'), $event->venueId);
        self::assertSame([Package::Premium, 'Seehaus Meilen', $manager->email()], [$event->package, $event->location, $event->email]);
        self::assertSame('free', $this->connection->fetchOne('SELECT package FROM venues'));
        self::assertSame('premium', $this->wish());
    }

    public function test_the_same_package_again_sends_nothing(): void
    {
        $url = $this->location($this->logInAsManager());
        $this->choose($this->open($url), 'premium');
        $page = $this->open($url);
        self::assertSame('premium', $page->filter('input[name="entry[package]"][checked]')->attr('value'));
        self::assertStringContainsString('Unser Team meldet sich bei dir', $page->filter('.entry-packages__requested')->text());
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

    public function test_gratis_sends_nothing_and_clears_the_wish(): void
    {
        $url = $this->location($this->logInAsManager());
        $this->choose($this->open($url), 'premium');
        $page = $this->open($url);
        $received = $this->listen();

        $this->choose($page, 'free');

        self::assertResponseStatusCodeSame(Response::HTTP_SEE_OTHER);
        self::assertCount(0, $received->events);
        self::assertNull($this->wish());
    }

    public function test_a_failed_mail_stores_nothing_and_says_so(): void
    {
        $page = $this->open($this->location($this->logInAsManager()));
        $received = $this->listen();
        $this->dispatcher()->addListener(MessageEvent::class, static function (MessageEvent $event): void {
            if ($event->isQueued()) {
                throw new TransportException('The mail server is gone.');
            }
        }, 50);

        $page = $this->choose($page, 'premium');

        self::assertResponseStatusCodeSame(Response::HTTP_SERVICE_UNAVAILABLE);
        self::assertNotSame('', $page->filter('.entry__column .form-error')->text());
        self::assertSame('premium', $page->filter('input[name="entry[package]"][checked]')->attr('value'));
        self::assertCount(0, $received->events);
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
        self::assertSame([$venue->id()], array_column($received->events, 'venueId'));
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
     * @return object{events: list<PackageRequested>}
     */
    private function listen(): object
    {
        $received = new class {
            /** @var list<PackageRequested> */
            public array $events = [];
        };
        $this->dispatcher()->addListener(PackageRequested::class, static function (PackageRequested $event) use ($received): void {
            $received->events[] = $event;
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
