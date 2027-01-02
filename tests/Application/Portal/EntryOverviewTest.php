<?php

declare(strict_types=1);

namespace App\Tests\Application\Portal;

use App\Factory\PortalVenueAccessFactory;
use App\Factory\SubmissionFactory;
use App\Factory\VenueFactory;
use App\Factory\VenuePhotoFactory;
use App\Factory\VenueTranslationFactory;
use App\Portal\Entity\PortalUser;
use App\Portal\Event\LocationSubmitted;
use App\Tests\Support\Portal\PortalSession;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\VenueStatus;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\Event\MessageEvent;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mime\Email;
use Zenstruck\Foundry\Test\Factories;

/**
 * The Übersicht (#104, R-86): every point with its value, "Veröffentlichen" and the way back online. A draft needs an
 * inquiry address to be submitted; the publish rule itself has no such gap.
 */
final class EntryOverviewTest extends WebTestCase
{
    use Factories;
    use PortalSession {
        setUp as private startPortalSession;
    }

    private const string ADDRESS = 'info@seehaus.example';
    private const array EVERYTHING = ['summary', 'main_kind', 'photo', 'inquiry_email'];
    private const array NO_ADDRESS = ['summary', 'main_kind', 'photo'];

    /** @var list<string> the subjects of every mail a submit tried to send */
    private array $mails = [];

    /** @var list<LocationSubmitted> */
    private array $events = [];

    protected function setUp(): void
    {
        $this->startPortalSession();

        $this->dispatcher()->addListener(MessageEvent::class, function (MessageEvent $event): void {
            $message = $event->getMessage();
            if ($event->isQueued() && $message instanceof Email) {
                $this->mails[] = (string) $message->getSubject();
            }
        }, 100);
    }

    public function test_a_publish_with_something_missing_names_it_and_writes_nothing(): void
    {
        $venue = $this->draft($this->logInAsManager(), ['summary', 'main_kind', 'inquiry_email']);

        $crawler = $this->client->request('GET', $this->url($venue));

        self::assertResponseIsSuccessful();
        $row = $crawler->filter('#punkt-photos');
        self::assertSame('fehlt, nötig zum Veröffentlichen', $row->filter('.entry-summary__needed')->text());
        self::assertSame($this->url($venue, 'fotos'), $row->filter('a')->attr('href'));
        self::assertCount(1, $crawler->filter('.entry-summary__needed'));

        $crawler = $this->press($venue);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertStringContainsString('Es fehlt: Mindestens ein Foto', $crawler->filter('.form-error')->text());
        self::assertSame('draft', $this->submissionStatus($venue));
        self::assertSame([], $this->mails);
    }

    /** The frame says "Es fehlt", so each gap reads as a noun and the word is not doubled (#45 F-m2). */
    public function test_every_gap_reads_as_a_noun_under_the_frame(): void
    {
        $venue = $this->draft($this->logInAsManager(), ['inquiry_email']);

        $crawler = $this->client->request('GET', $this->url($venue));

        self::assertSame(['Art', 'Fotos', 'Text'], $crawler->filter('.entry-summary__needed')->each(static fn (Crawler $value): string => $value->ancestors()->first()->filter('dt')->text()));

        $crawler = $this->press($venue);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $error = $crawler->filter('.form-error')->text();
        self::assertSame('Die Location ist noch nicht vollständig. Es fehlt: Kurztext, Haupt-Art, Mindestens ein Foto', $error);
        self::assertSame(1, substr_count($error, 'fehlt'));
    }

    public function test_the_rights_checkbox_is_required(): void
    {
        $venue = $this->draft($this->logInAsManager());

        $crawler = $this->press($venue, rights: false);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertStringContainsString('Bitte bestätige, dass du', $crawler->filter('form[name="entry"]')->text());
        self::assertStringContainsString('Bitte setze ganz unten das Häkchen', $crawler->filter('.form-error[role="alert"]')->text());
        self::assertSame('draft', $this->submissionStatus($venue));
        self::assertSame([], $this->mails);
    }

    public function test_a_draft_without_inquiry_address_cannot_be_submitted(): void
    {
        $venue = $this->draft($this->logInAsManager(), self::NO_ADDRESS);

        $crawler = $this->client->request('GET', $this->url($venue));

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('#punkt-inquiry-email .entry-summary__needed'));
        self::assertCount(1, $crawler->filter('.entry-summary__needed'));

        $crawler = $this->press($venue);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertStringContainsString('Es fehlt: E-Mail für Anfragen', $crawler->filter('.form-error')->text());
        self::assertSame('draft', $this->submissionStatus($venue));
        self::assertSame([], $this->mails);
    }

    public function test_a_rejected_location_without_inquiry_address_gets_the_hint_and_may_submit(): void
    {
        $venue = $this->venue($this->logInAsManager(), self::NO_ADDRESS);
        SubmissionFactory::new()->rejected()->create(['venue' => $venue]);

        $crawler = $this->client->request('GET', $this->url($venue));

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('.entry-summary__needed'));
        self::assertSame($this->url($venue, 'kontakt'), $crawler->selectLink('Für diese Location ist keine E-Mail-Adresse für Anfragen hinterlegt. Trage sie im Kontakt ein.')->attr('href'));

        $this->press($venue);

        self::assertResponseRedirects($this->url($venue), Response::HTTP_SEE_OTHER);
        self::assertSame('submitted', $this->submissionStatus($venue));
    }

    public function test_a_claimed_location_without_inquiry_address_may_submit(): void
    {
        $venue = $this->venue($this->logInAsManager(), self::NO_ADDRESS);

        $this->press($venue);

        self::assertResponseRedirects($this->url($venue), Response::HTTP_SEE_OTHER);
        self::assertSame('submitted', $this->submissionStatus($venue));
    }

    public function test_submit_sets_submitted_stores_rights_and_shows_wird_geprueft(): void
    {
        $manager = $this->logInAsManager();
        $venue = $this->draft($manager);

        $this->press($venue);

        self::assertResponseRedirects($this->url($venue), Response::HTTP_SEE_OTHER);
        $row = $this->connection->fetchAssociative('SELECT status, submitted_by, rights_confirmed_at FROM portal_submissions WHERE venue_id = ?', [$venue->id()]);
        self::assertIsArray($row);
        self::assertSame('submitted', $row['status']);
        self::assertSame($manager->id(), $row['submitted_by']);
        self::assertNotNull($row['rights_confirmed_at']);

        $crawler = $this->client->followRedirect();

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Wird geprüft', $crawler->filter('[role="status"]')->text());
        self::assertCount(0, $crawler->filter('form[name="entry"]'));
    }

    public function test_submit_sends_two_mails_and_fires_the_event(): void
    {
        $manager = $this->logInAsManager();
        $venue = $this->draft($manager);
        $this->recordTheEvent();

        $this->press($venue);

        self::assertResponseRedirects($this->url($venue), Response::HTTP_SEE_OTHER);
        self::assertSame(['Wir prüfen '.$venue->name(), 'Neue Location zur Prüfung: '.$venue->name()], $this->mails);
        self::assertEmailCount(2);
        self::assertCount(1, $this->events);
        self::assertSame($venue->id(), $this->events[0]->venueId);
        self::assertSame($venue->name(), $this->events[0]->venueName);
        self::assertSame($manager->email(), $this->events[0]->email);
        self::assertSame($manager->firstName(), $this->events[0]->firstName);
        self::assertSame($manager->lastName(), $this->events[0]->lastName);
    }

    public function test_a_failing_mail_does_not_stop_the_event(): void
    {
        $venue = $this->draft($this->logInAsManager());
        $this->recordTheEvent();
        $this->failTheNotice();

        $this->press($venue);

        self::assertResponseRedirects($this->url($venue), Response::HTTP_SEE_OTHER);
        self::assertCount(1, $this->events);
        self::assertSame('submitted', $this->submissionStatus($venue));
    }

    public function test_a_second_post_sends_nothing(): void
    {
        $venue = $this->draft($this->logInAsManager());
        $form = $this->form($venue);

        $this->client->submit($form, ['entry[rights]' => '1']);
        $this->client->submit($form, ['entry[rights]' => '1']);

        self::assertResponseRedirects($this->url($venue), Response::HTTP_SEE_OTHER);
        self::assertCount(2, $this->mails);
        self::assertSame('submitted', $this->submissionStatus($venue));
    }

    public function test_editing_stays_open_during_the_review(): void
    {
        $venue = $this->venue($this->logInAsManager());
        SubmissionFactory::new()->submitted()->create(['venue' => $venue]);

        $form = $this->client->request('GET', $this->url($venue, 'text'))->filter('form[name="entry"]')->form();
        $this->client->submit($form, ['entry[summary]' => 'Während der Prüfung geändert.']);

        self::assertResponseRedirects($this->url($venue, 'kapitel/3'), Response::HTTP_SEE_OTHER);
        self::assertSame('Während der Prüfung geändert.', $this->connection->fetchOne("SELECT summary FROM venue_translations WHERE venue_id = ? AND locale = 'de'", [$venue->id()]));
        self::assertSame('submitted', $this->submissionStatus($venue));
    }

    public function test_the_rejected_reason_is_shown(): void
    {
        $venue = $this->venue($this->logInAsManager());
        SubmissionFactory::new()->rejected()->create(['venue' => $venue]);

        $crawler = $this->client->request('GET', $this->url($venue));

        self::assertResponseIsSuccessful();
        self::assertSame('Die Angaben reichen nicht aus.', $crawler->filter('section[aria-labelledby="entry-rejected"] p')->text());
        self::assertSame('Veröffentlichen', $this->button($crawler));
    }

    public function test_the_button_says_wieder_veroeffentlichen_for_an_offline_location(): void
    {
        $manager = $this->logInAsManager();
        $accepted = $this->venue($manager);
        SubmissionFactory::new()->accepted()->create(['venue' => $accepted]);
        $claimed = $this->venue($manager);
        $draft = $this->draft($manager);

        self::assertSame('Wieder veröffentlichen', $this->button($this->client->request('GET', $this->url($accepted))));
        self::assertSame('Wieder veröffentlichen', $this->button($this->client->request('GET', $this->url($claimed))));
        self::assertSame('Veröffentlichen', $this->button($this->client->request('GET', $this->url($draft))));
    }

    public function test_every_point_shows_its_value_or_fehlt(): void
    {
        $venue = $this->draft($this->logInAsManager());
        $this->connection->executeStatement("UPDATE venues SET contact_person = 'Anna Muster', phone = '+41441234567', capacity_min = 20, capacity_max = 120 WHERE id = ?", [$venue->id()]);

        $crawler = $this->client->request('GET', $this->url($venue));

        self::assertSame(
            ['Art', 'Lage', 'Name und Adresse', 'Gäste', 'Nutzung', 'Paket', 'Trauung', 'Ausstattung', 'Essen', 'Fotos', 'Stil', 'Text', 'Foto der Gastgeber', 'Kontakt', 'E-Mail für Anfragen'],
            $crawler->filter('.entry-summary dt')->each(static fn (Crawler $name): string => $name->text()),
        );
        $value = static fn (string $row): string => $crawler->filter('#punkt-'.$row.' dd')->first()->text();
        self::assertStringStartsWith('20 bis 120 Gäste', $value('guests'));
        self::assertStringContainsString($venue->name(), $value('address'));
        self::assertSame('1 Foto', $value('photos'));
        self::assertSame('Ein Haus am See.', $value('text'));
        self::assertSame('Anna Muster, +41441234567', $value('contact'));
        self::assertSame(self::ADDRESS, $value('inquiry-email'));
        self::assertSame('Gratis', $value('package'));
        foreach (['setting', 'usage', 'ceremony', 'features', 'food', 'style', 'hosts-photo'] as $row) {
            self::assertSame('fehlt', $value($row), $row);
        }
        self::assertStringNotContainsString('term.', $crawler->filter('.entry-summary')->text());
    }

    public function test_aendern_leads_to_the_screen(): void
    {
        $venue = $this->draft($this->logInAsManager());

        $links = $this->client->request('GET', $this->url($venue))->filter('.entry-summary__change a');

        self::assertCount(15, $links);
        self::assertSame('Ändern: Art', $links->first()->text());
        foreach ($links->each(static fn (Crawler $link): string => (string) $link->attr('href')) as $href) {
            $this->client->request('GET', $href);
            self::assertResponseIsSuccessful($href);
        }
    }

    public function test_a_requested_package_stays_on_the_page(): void
    {
        $venue = $this->draft($this->logInAsManager());
        $this->connection->executeStatement("UPDATE portal_submissions SET requested_package = 'premium' WHERE venue_id = ?", [$venue->id()]);

        $crawler = $this->client->request('GET', $this->url($venue));

        self::assertSame('Premium', $crawler->filter('#punkt-package dd')->first()->text());
        self::assertSame('free', $this->connection->fetchOne('SELECT package FROM venues WHERE id = ?', [$venue->id()]));
    }

    public function test_opening_the_overview_stores_no_screen(): void
    {
        $venue = $this->draft($this->logInAsManager());

        $this->client->request('GET', $this->url($venue));

        self::assertResponseIsSuccessful();
        self::assertNull($this->connection->fetchOne('SELECT current_screen FROM portal_submissions WHERE venue_id = ?', [$venue->id()]));
    }

    /**
     * An unpublished location of `$manager` without a submission row, holding only the given gap codes.
     *
     * @param list<string> $has
     */
    private function venue(PortalUser $manager, array $has = self::EVERYTHING): Venue
    {
        $factory = \in_array('main_kind', $has, true) ? VenueFactory::new()->mainKind() : VenueFactory::new();
        $venue = $factory->withoutLocation()->create(['status' => VenueStatus::Unpublished]);
        VenueTranslationFactory::createOne(['venue' => $venue, 'summary' => \in_array('summary', $has, true) ? 'Ein Haus am See.' : '']);
        if (\in_array('photo', $has, true)) {
            VenuePhotoFactory::createOne(['venue' => $venue]);
        }
        if (\in_array('inquiry_email', $has, true)) {
            $this->connection->executeStatement('UPDATE venues SET inquiry_email = ? WHERE id = ?', [self::ADDRESS, $venue->id()]);
        }
        PortalVenueAccessFactory::new()->active()->create(['user' => $manager, 'venue' => $venue]);

        return $venue;
    }

    /**
     * @param list<string> $has
     */
    private function draft(PortalUser $manager, array $has = self::EVERYTHING): Venue
    {
        $venue = $this->venue($manager, $has);
        SubmissionFactory::createOne(['venue' => $venue]);

        return $venue;
    }

    private function press(Venue $venue, bool $rights = true): Crawler
    {
        return $this->client->submit($this->form($venue), $rights ? ['entry[rights]' => '1'] : []);
    }

    private function form(Venue $venue): Form
    {
        return $this->client->request('GET', $this->url($venue))->filter('form[name="entry"]')->form();
    }

    private function button(Crawler $crawler): string
    {
        return $crawler->filter('button.entry__next')->text();
    }

    private function recordTheEvent(): void
    {
        $this->dispatcher()->addListener(LocationSubmitted::class, function (LocationSubmitted $event): void {
            $this->events[] = $event;
        });
    }

    private function failTheNotice(): void
    {
        $this->dispatcher()->addListener(MessageEvent::class, static function (MessageEvent $event): void {
            $message = $event->getMessage();
            if ($event->isQueued() && $message instanceof Email && str_starts_with((string) $message->getSubject(), 'Neue Location zur Prüfung')) {
                throw new TransportException('The mail server is gone.');
            }
        }, 50);
    }

    private function dispatcher(): EventDispatcherInterface
    {
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);

        return $dispatcher;
    }

    private function submissionStatus(Venue $venue): mixed
    {
        return $this->connection->fetchOne('SELECT status FROM portal_submissions WHERE venue_id = ?', [$venue->id()]);
    }

    private function url(Venue $venue, string $screen = 'uebersicht'): string
    {
        return '/konto/locations/'.$venue->number().'/eintragen/'.$screen;
    }
}
