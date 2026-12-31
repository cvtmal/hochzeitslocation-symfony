<?php

declare(strict_types=1);

namespace App\Tests\Application\Portal;

use App\Cms\ValueObject\VenueCard;
use App\Factory\PortalVenueAccessFactory;
use App\Portal\Entity\PortalUser;
use App\Portal\ValueObject\LocationCard;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Http\RecordingHttpCachePurger;
use App\Tests\Support\Portal\PortalSession;
use App\Tests\Support\Venues\DetailVenues;
use App\Venues\Command\ChangeVenueBilling;
use App\Venues\Command\ChangeVenueCapacity;
use App\Venues\Command\ChangeVenueContact;
use App\Venues\Command\ChangeVenueFaqEntries;
use App\Venues\Command\ChangeVenueOffer;
use App\Venues\Command\ChangeVenuePartners;
use App\Venues\Command\ChangeVenuePrices;
use App\Venues\Command\ChangeVenueRegions;
use App\Venues\Command\ChangeVenueStory;
use App\Venues\Command\ChangeVenueTeamNote;
use App\Venues\Command\ChangeVenueTerms;
use App\Venues\Command\ChangeVenueTexts;
use App\Venues\Command\ChangeVenueWeddingFacts;
use App\Venues\Command\ChangeVenueWeddingPackages;
use App\Venues\Command\RelocateVenue;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\VenueKind;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Test\Factories;

/**
 * Every card of the manager's editor through the page's real form (POR-4, POR-8, POR-9; one form since #86), and
 * what stays with staff: a crafted field is refused by the form, a staff card's fields change nothing.
 */
final class LocationCardsTest extends WebTestCase
{
    use Factories;
    use ImportsTownDataset;
    use PortalSession;

    private const string NEW_SUMMARY = 'Ein neuer Kurztext.';
    private const array TEXTS_CHANGE = ['texts' => ['de' => ['summary' => self::NEW_SUMMARY]]];
    private const array CAPACITY_CHANGE = ['capacityMax' => '95'];
    /** A region a manager may state; the provider is static, so `post()` turns the slug into its id. */
    private const string STATED_REGION = 'emmental';

    /**
     * @return iterable<string, array{LocationCard, array<string, mixed>, class-string, string}>
     */
    public static function cards(): iterable
    {
        yield 'capacity' => [LocationCard::Capacity, self::CAPACITY_CHANGE, ChangeVenueCapacity::class, 'capacityMax'];
        yield 'terms' => [LocationCard::Terms, ['setting' => ['lake']], ChangeVenueTerms::class, 'terms.setting'];
        yield 'address' => [LocationCard::Address, ['street' => 'Seeweg 3'], RelocateVenue::class, 'street'];
        yield 'regions' => [LocationCard::Regions, ['stated' => [self::STATED_REGION]], ChangeVenueRegions::class, 'stated'];
        yield 'texts' => [LocationCard::Texts, self::TEXTS_CHANGE, ChangeVenueTexts::class, 'texts.de.summary'];
        yield 'wedding' => [LocationCard::Wedding, ['overnightRooms' => '12'], ChangeVenueWeddingFacts::class, 'overnightRooms'];
        yield 'prices' => [LocationCard::Prices, ['menuFrom' => '150'], ChangeVenuePrices::class, 'menuFrom'];
        yield 'wedding_packages' => [LocationCard::WeddingPackages, ['rows' => ['0' => ['title' => 'Apéro', 'price' => '45', 'priceUnit' => 'per_guest']]], ChangeVenueWeddingPackages::class, 'rows'];
        yield 'story' => [LocationCard::Story, ['videoUrl' => 'https://youtu.be/dQw4w9WgXcQ'], ChangeVenueStory::class, 'videoUrl'];
        yield 'partners' => [LocationCard::Partners, ['rows' => ['0' => ['category' => 'dj', 'name' => 'DJ Muster']]], ChangeVenuePartners::class, 'rows'];
        yield 'contact' => [LocationCard::Contact, ['contactPerson' => 'Anna Muster'], ChangeVenueContact::class, 'contactPerson'];
        yield 'faq' => [LocationCard::Faq, ['rows' => ['0' => ['question' => 'Gibt es Parkplätze?', 'answer' => 'Ja, 40 vor dem Haus.']]], ChangeVenueFaqEntries::class, 'rows'];
        yield 'billing' => [LocationCard::Billing, ['legalName' => 'Muster AG'], ChangeVenueBilling::class, 'legalName'];
        yield 'offer' => [LocationCard::Offer, ['offerUntil' => '2030-03-31'], ChangeVenueOffer::class, 'offerUntil'];
        yield 'team_note' => [LocationCard::TeamNote, ['teamNote' => 'Bitte vor 9 Uhr anrufen.'], ChangeVenueTeamNote::class, 'teamNote'];
    }

    public function test_the_provider_covers_every_card(): void
    {
        $covered = array_map(static fn (array $row): LocationCard => $row[0], array_values(iterator_to_array(self::cards())));

        self::assertSame(LocationCard::cases(), $covered);
    }

    /**
     * @param array<string, mixed> $change
     * @param class-string         $command
     */
    #[DataProvider('cards')]
    public function test_a_card_saves_marks_purges_and_audits_the_manager(LocationCard $card, array $change, string $command, string $changedField): void
    {
        $manager = $this->logInAsManager();
        $venue = $this->managedVenue($manager);

        $this->post($card, $venue, $change);

        self::assertResponseRedirects($this->url($venue));
        // A regions save stamps no `cms_edited_at` (#60): no import can overwrite a region.
        $cmsEditedAt = $this->connection->fetchOne('SELECT cms_edited_at FROM venues WHERE id = ?', [$venue->id()]);
        LocationCard::Regions === $card ? self::assertNull($cmsEditedAt) : self::assertNotNull($cmsEditedAt);
        self::assertSame([$venue->number()], $this->purger()->venues);

        $rows = $this->connection->fetchAllAssociative("SELECT actor_type, portal_user_id, command, changes FROM admin_audit_log WHERE subject_type = 'venue' AND subject_id = ?", [(string) $venue->number()]);
        self::assertCount(1, $rows);
        self::assertSame(['portal_user', $manager->id(), $command], [$rows[0]['actor_type'], $rows[0]['portal_user_id'], $rows[0]['command']]);
        $changes = json_decode((string) $rows[0]['changes'], true);
        self::assertIsArray($changes);
        self::assertSame([$changedField], $changes['changed']);
    }

    public function test_the_maximum_reaches_the_venue_and_leaves_the_minimum(): void
    {
        $venue = $this->managedVenue($this->logInAsManager());
        $this->connection->executeStatement('UPDATE venues SET capacity_min = 40 WHERE id = ?', [$venue->id()]);

        $this->post(LocationCard::Capacity, $venue, self::CAPACITY_CHANGE);

        self::assertResponseRedirects();
        self::assertSame([40, 95], $this->connection->fetchNumeric('SELECT capacity_min, capacity_max FROM venues WHERE id = ?', [$venue->id()]));
    }

    public function test_minimum_ideal_range_and_maximum_are_stored_and_shown(): void
    {
        $venue = $this->managedVenue($this->logInAsManager());
        $numbers = ['capacityMin' => '30', 'capacityIdealMin' => '60', 'capacityIdealMax' => '90', 'capacityMax' => '150'];

        $this->post(LocationCard::Capacity, $venue, $numbers);

        self::assertResponseRedirects($this->url($venue));
        self::assertSame([30, 60, 90, 150], $this->guestNumbers($venue));
        $crawler = $this->client->followRedirect();
        foreach ($numbers as $field => $value) {
            self::assertSame($value, $crawler->filter('#venue_capacity_'.$field)->attr('value'), $field);
        }
        self::assertSame('Mindestens', $crawler->filter('label[for="venue_capacity_capacityMin"]')->text());
    }

    /**
     * @return iterable<string, array{array<string, string>, string, string}> values, field marked, its message
     */
    public static function refusedNumbers(): iterable
    {
        yield 'minimum above maximum' => [['capacityMin' => '200', 'capacityMax' => '150'], 'capacityMax', 'Die maximale Anzahl Gäste ist kleiner als die minimale.'];
        yield 'ideal range 100 to 90' => [['capacityMin' => '', 'capacityIdealMin' => '100', 'capacityIdealMax' => '90', 'capacityMax' => '150'], 'capacityIdealMax', '«Ideal für»: «bis» ist kleiner als «von».'];
        yield 'ideal range 10 to 200' => [['capacityMin' => '', 'capacityIdealMin' => '10', 'capacityIdealMax' => '200', 'capacityMax' => '150'], 'capacityIdealMax', '«Ideal für» muss zwischen der minimalen und der maximalen Anzahl Gäste liegen.'];
    }

    /**
     * @param array<string, string> $values
     */
    #[DataProvider('refusedNumbers')]
    public function test_guest_numbers_that_do_not_fit_are_a_422_with_a_sentence(array $values, string $field, string $message): void
    {
        $venue = $this->managedVenue($this->logInAsManager());
        $before = $this->guestNumbers($venue);

        $crawler = $this->post(LocationCard::Capacity, $venue, $values);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame('true', $crawler->filter('#venue_capacity_'.$field)->attr('aria-invalid'));
        self::assertStringContainsString($message, $crawler->filter('#venue_capacity_'.$field.'_error')->text());
        self::assertSame($before, $this->guestNumbers($venue));
    }

    public function test_the_note_to_the_team_is_stored_shown_and_can_be_emptied(): void
    {
        $venue = $this->managedVenue($this->logInAsManager());
        $note = "Bitte vor 9 Uhr anrufen.\nDas Tor hat den Code <12>.";

        // A browser submits a textarea with CRLF.
        $this->post(LocationCard::TeamNote, $venue, ['teamNote' => str_replace("\n", "\r\n", $note)]);

        self::assertResponseRedirects($this->url($venue));
        self::assertSame($note, $this->teamNote($venue));
        self::assertSame($note, $this->client->followRedirect()->filter('#venue_team_note_teamNote')->text(null, false));

        $this->post(LocationCard::TeamNote, $venue, ['teamNote' => ' ']);

        self::assertResponseRedirects($this->url($venue));
        self::assertNull($this->teamNote($venue));
    }

    public function test_a_note_above_1000_characters_is_a_422_and_not_stored(): void
    {
        $venue = $this->managedVenue($this->logInAsManager());

        $this->post(LocationCard::TeamNote, $venue, ['teamNote' => str_repeat('ä', 1000)]);
        self::assertResponseRedirects($this->url($venue));

        $crawler = $this->post(LocationCard::TeamNote, $venue, ['teamNote' => str_repeat('b', 1001)]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame('true', $crawler->filter('#venue_team_note_teamNote')->attr('aria-invalid'));
        self::assertSame(str_repeat('ä', 1000), $this->teamNote($venue));
    }

    /**
     * #96: the three texts on the cards both editors share save here too.
     */
    public function test_salutation_free_kind_and_further_languages_are_stored_and_shown(): void
    {
        $venue = $this->managedVenue($this->logInAsManager());

        $this->post(LocationCard::Contact, $venue, ['salutation' => 'ms']);
        self::assertResponseRedirects($this->url($venue));
        $this->post(LocationCard::Terms, $venue, ['mainKind' => 'special', 'texts' => ['de' => ['customKind' => 'Zirkuszelt']]]);
        self::assertResponseRedirects($this->url($venue));
        $this->post(LocationCard::Wedding, $venue, ['texts' => ['de' => ['languagesOther' => 'Portugiesisch']]]);
        self::assertResponseRedirects($this->url($venue));

        self::assertSame(['ms', 'special', 'Zirkuszelt', 'Portugiesisch'], $this->connection->fetchNumeric(
            "SELECT v.contact_salutation, v.main_kind, t.custom_kind, t.languages_other FROM venues v JOIN venue_translations t ON t.venue_id = v.id AND t.locale = 'de' WHERE v.id = ?",
            [$venue->id()],
        ));
        $crawler = $this->client->followRedirect();
        self::assertSame('ms', $crawler->filter('#venue_contact_salutation option[selected]')->attr('value'));
        self::assertSame('Zirkuszelt', $crawler->filter('#venue_terms_texts_de_customKind')->attr('value'));
        self::assertSame('Portugiesisch', $crawler->filter('#venue_wedding_texts_de_languagesOther')->attr('value'));
    }

    public function test_a_texts_save_keeps_the_stored_meta_description(): void
    {
        $venue = $this->managedVenue($this->logInAsManager());
        $this->connection->executeStatement("UPDATE venue_translations SET meta_description = 'Von früher.' WHERE venue_id = ?", [$venue->id()]);

        $this->client->request('GET', $this->url($venue));
        self::assertSelectorExists('#venue_texts_texts_de_summary');
        self::assertSelectorNotExists('#venue_texts_texts_de_metaDescription');

        $this->post(LocationCard::Texts, $venue, self::TEXTS_CHANGE);

        self::assertResponseRedirects($this->url($venue));
        self::assertSame([self::NEW_SUMMARY, 'Von früher.'], $this->connection->fetchNumeric("SELECT summary, meta_description FROM venue_translations WHERE venue_id = ? AND locale = 'de'", [$venue->id()]));
    }

    public function test_an_unchanged_save_leaves_no_trace(): void
    {
        $venue = $this->managedVenue($this->logInAsManager());

        $this->post(LocationCard::Texts, $venue);

        self::assertResponseRedirects($this->url($venue));
        self::assertSame(0, $this->auditRows($venue));
        self::assertNull($this->connection->fetchOne('SELECT cms_edited_at FROM venues WHERE id = ?', [$venue->id()]));
        self::assertSame([], $this->purger()->venues);
    }

    /**
     * The old `UrlType` stored a dotted handle typed without `@` as `https://remise.rebhalde`, which names no profile.
     * Sent back untouched it stays as stored and blocks nothing; only a changed value is checked (small-ux-followups F-M1).
     */
    public function test_an_untouched_unreadable_instagram_does_not_block_the_contact_card(): void
    {
        $venue = $this->managedVenue($this->logInAsManager());
        $this->connection->executeStatement("UPDATE venues SET instagram = 'https://remise.rebhalde' WHERE id = ?", [$venue->id()]);

        $this->post(LocationCard::Contact, $venue, ['contactPerson' => 'Anna Muster']);

        self::assertResponseRedirects($this->url($venue));
        self::assertSame(['Anna Muster', 'https://remise.rebhalde'], $this->connection->fetchNumeric('SELECT contact_person, instagram FROM venues WHERE id = ?', [$venue->id()]));
        $changes = json_decode((string) $this->connection->fetchOne("SELECT changes FROM admin_audit_log WHERE subject_type = 'venue' AND subject_id = ?", [(string) $venue->number()]), true);
        self::assertIsArray($changes);
        self::assertSame(['contactPerson'], $changes['changed']);
    }

    public function test_a_changed_instagram_that_names_no_profile_is_refused(): void
    {
        $venue = $this->managedVenue($this->logInAsManager());
        $this->connection->executeStatement("UPDATE venues SET instagram = 'https://remise.rebhalde' WHERE id = ?", [$venue->id()]);

        $crawler = $this->post(LocationCard::Contact, $venue, ['instagram' => 'https://www.remise.example', 'contactPerson' => 'Anna Muster']);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame('true', $crawler->filter('#venue_contact_instagram')->attr('aria-invalid'));
        self::assertSame([null, 'https://remise.rebhalde'], $this->connection->fetchNumeric('SELECT contact_person, instagram FROM venues WHERE id = ?', [$venue->id()]));
    }

    /**
     * One crafted field per case: together, a field that had slipped into the form would hide behind the others.
     *
     * @return iterable<string, array{LocationCard, array<string, mixed>, array<string, mixed>}>
     */
    public static function craftedFields(): iterable
    {
        yield 'name' => [LocationCard::Texts, self::TEXTS_CHANGE, ['name' => 'Neuer Name']];
        yield 'slug' => [LocationCard::Texts, self::TEXTS_CHANGE, ['slug' => 'neuer-slug']];
        yield 'package' => [LocationCard::Texts, self::TEXTS_CHANGE, ['package' => 'premium']];
        yield 'award' => [LocationCard::Texts, self::TEXTS_CHANGE, ['award' => 'empfehlung']];
        yield 'the slug of a language' => [LocationCard::Texts, self::TEXTS_CHANGE, ['texts' => ['de' => ['slug' => 'neuer-slug']]]];
        yield 'name of the capacity card' => [LocationCard::Capacity, self::CAPACITY_CHANGE, ['name' => 'Neuer Name']];
        yield 'the meta description' => [LocationCard::Texts, self::TEXTS_CHANGE, ['texts' => ['de' => ['metaDescription' => 'Neu.']]]];
    }

    /**
     * @param array<string, mixed> $change
     * @param array<string, mixed> $crafted
     */
    #[DataProvider('craftedFields')]
    public function test_a_crafted_field_is_a_422_and_changes_nothing(LocationCard $card, array $change, array $crafted): void
    {
        $venue = $this->managedVenue($this->logInAsManager());
        $before = $this->staffFields($venue);

        $this->post($card, $venue, array_replace_recursive($change, $crafted));

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame($before, $this->staffFields($venue));
        self::assertSame(0, $this->auditRows($venue));
    }

    public function test_the_same_posts_without_a_crafted_field_save(): void
    {
        $venue = $this->managedVenue($this->logInAsManager());

        $this->post(LocationCard::Texts, $venue, self::TEXTS_CHANGE);
        self::assertResponseRedirects($this->url($venue));

        $this->post(LocationCard::Capacity, $venue, self::CAPACITY_CHANGE);
        self::assertResponseRedirects($this->url($venue));

        self::assertSame(2, $this->auditRows($venue));
    }

    /**
     * #86: the page posts every card to one route. Staff's cards and fields are not among the page's forms, so
     * posting them along changes nothing; the old card routes of staff answer nothing either.
     */
    public function test_staff_fields_posted_by_a_manager_change_nothing(): void
    {
        $venue = $this->managedVenue($this->logInAsManager());
        $url = $this->url($venue);
        $crawler = $this->client->request('GET', $url);
        $token = (string) $crawler->filter('meta[name="csrf-token"]')->attr('content');
        $form = $crawler->filter('form#location-form')->form();
        $before = $this->staffFields($venue);

        $this->client->request('POST', $form->getUri(), array_replace_recursive($form->getPhpValues(), [
            'venue_basics' => ['name' => 'Neuer Name'],
            'venue_package' => ['package' => 'premium', 'award' => 'empfehlung'],
            'venue_regions' => ['primary' => $this->regionId('schwyz'), 'primaryLocked' => '1'],
        ]));

        self::assertResponseRedirects($url);
        self::assertSame($before, $this->staffFields($venue));
        self::assertSame(['package' => 'free', 'award' => null], $this->connection->fetchAssociative('SELECT package, award FROM venues WHERE id = ?', [$venue->id()]));
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM venue_regions WHERE venue_id = ?', [$venue->id()]));
        self::assertSame(0, $this->auditRows($venue));

        foreach (['stammdaten', 'bewertung', 'loeschen', 'regionen'] as $segment) {
            $this->client->request('POST', $url.'/'.$segment, ['venue_basics' => ['name' => 'Neuer Name']]);

            self::assertContains($this->client->getResponse()->getStatusCode(), [Response::HTTP_NOT_FOUND, Response::HTTP_METHOD_NOT_ALLOWED], $segment);
        }

        $this->client->request('PUT', '/konto/api/locations/'.$venue->number().'/photos/0199f0d0-0000-7000-8000-000000000001/room', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_CSRF_TOKEN' => $token,
        ], content: '{"roomId":null}');

        self::assertContains($this->client->getResponse()->getStatusCode(), [Response::HTTP_NOT_FOUND, Response::HTTP_METHOD_NOT_ALLOWED]);
        self::assertSame($before, $this->staffFields($venue));
    }

    /**
     * #71 (S19, D15): `/konto` renders the staff's cards, so the manager reads the same package lines.
     */
    public function test_a_gratis_location_says_what_the_package_hides_on_the_profile(): void
    {
        $venue = $this->managedVenue($this->logInAsManager());

        $crawler = $this->client->request('GET', $this->url($venue));

        self::assertResponseIsSuccessful();
        self::assertContains(
            'Im Paket Gratis zeigt das Profil Telefon, E-Mail, Website, Instagram und Ansprechperson nicht. Anfragen über das Formular kommen weiterhin an.',
            $crawler->filter('.package-notice')->each(static fn (Crawler $notice): string => $notice->text()),
        );
        self::assertSame('Im Paket Gratis zeigt das Profil die Häufigen Fragen nicht.', $crawler->filter('#haeufige-fragen .package-notice')->text());
    }

    /**
     * #65 (D5): the package and the award are staff's. `LocationCard` is the manager's own list, so `/konto` shows
     * no card "Paket" and has no route for one.
     */
    public function test_the_manager_has_no_package_card(): void
    {
        $venue = $this->managedVenue($this->logInAsManager());
        $url = $this->url($venue);

        $crawler = $this->client->request('GET', $url);

        self::assertResponseIsSuccessful();
        self::assertNotContains(VenueCard::Package->value, array_map(static fn (LocationCard $card): string => $card->value, LocationCard::cases()));
        $titles = $crawler->filter('[id^="venue-card-"]')->each(static fn (Crawler $title): string => $title->text());
        self::assertCount(\count(LocationCard::cases()), $titles);
        self::assertNotContains('Paket', $titles);
        self::assertCount(0, $crawler->filter('form[name="'.VenueCard::Package->formName().'"], #'.VenueCard::Package->anchor()));
        self::assertCount(0, $crawler->filter('[name$="[package]"], [name$="[award]"]'));

        $this->client->request('POST', $url.'/'.VenueCard::Package->anchor(), [VenueCard::Package->formName() => ['package' => 'premium', 'award' => 'empfehlung']]);

        self::assertContains($this->client->getResponse()->getStatusCode(), [Response::HTTP_NOT_FOUND, Response::HTTP_METHOD_NOT_ALLOWED]);
        self::assertSame(['package' => 'free', 'award' => null], $this->connection->fetchAssociative('SELECT package, award FROM venues WHERE id = ?', [$venue->id()]));
        self::assertSame(0, $this->auditRows($venue));
    }

    public function test_a_stale_save_is_a_409_that_keeps_the_input_and_links_to_the_card(): void
    {
        $venue = $this->managedVenue($this->logInAsManager());
        $url = $this->url($venue);

        $crawler = $this->client->request('GET', $url);
        $form = $crawler->filter('form#location-form')->form();
        $this->connection->executeStatement("UPDATE venues SET updated_at = updated_at + INTERVAL '1 hour' WHERE id = ?", [$venue->id()]);
        $crawler = $this->client->submit($form, ['venue_texts[texts][de][summary]' => self::NEW_SUMMARY]);

        self::assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        self::assertSame(self::NEW_SUMMARY, $crawler->filter('#venue_texts_texts_de_summary')->text());
        self::assertStringContainsString('Diese Location wurde inzwischen geändert', $crawler->filter('#texte')->text());
        self::assertSame($url.'#texte', $crawler->filter('#texte .venue-card__stale a')->attr('href'));
        self::assertSame('Ein kleines Gartenhaus.', $this->connection->fetchOne("SELECT summary FROM venue_translations WHERE venue_id = ? AND locale = 'de'", [$venue->id()]));
        self::assertSame(0, $this->auditRows($venue));
    }

    /**
     * Sends what a browser would send for one card of the page's form, plus `$fields` over it: the other cards are
     * left out, so only this card is submitted (#86 P-1). Not `submit()`: a crafted field is no form field.
     *
     * @param array<string, mixed> $fields
     */
    private function post(LocationCard $card, Venue $venue, array $fields = []): Crawler
    {
        $crawler = $this->client->request('GET', $this->url($venue));
        $form = $crawler->filter('form#location-form')->form();
        $values = $form->getPhpValues();
        self::assertArrayHasKey($card->formName(), $values);
        if (isset($fields['stated']) && \is_array($fields['stated'])) {
            $fields['stated'] = array_map(fn (mixed $slug): string => $this->regionId((string) $slug), $fields['stated']);
        }

        return $this->client->request('POST', $form->getUri(), [$card->formName() => array_replace_recursive($values[$card->formName()], $fields)]);
    }

    private function regionId(string $slug): string
    {
        $id = $this->connection->fetchOne('SELECT id FROM regions WHERE slug = ?', [$slug]);
        self::assertIsString($id);

        return $id;
    }

    private function managedVenue(PortalUser $manager): Venue
    {
        // Published, so it has a Haupt-Art: without one the Merkmale card saves nothing (#59).
        $venue = DetailVenues::minimal(mainKind: VenueKind::Hall);
        PortalVenueAccessFactory::new()->active()->create(['user' => $manager, 'venue' => $venue]);

        return $venue;
    }

    private function teamNote(Venue $venue): mixed
    {
        return $this->connection->fetchOne('SELECT team_note FROM venues WHERE id = ?', [$venue->id()]);
    }

    /**
     * @return array<string, mixed>
     */
    private function staffFields(Venue $venue): array
    {
        $row = $this->connection->fetchAssociative(
            <<<'SQL'
                SELECT v.name, v.package, v.award, v.capacity_min, v.capacity_max, v.cms_edited_at, t.slug, t.summary
                FROM venues v
                JOIN venue_translations t ON t.venue_id = v.id AND t.locale = 'de'
                WHERE v.id = ?
                SQL,
            [$venue->id()],
        );
        self::assertIsArray($row);

        return $row;
    }

    /**
     * @return list<mixed>
     */
    private function guestNumbers(Venue $venue): array
    {
        $row = $this->connection->fetchNumeric('SELECT capacity_min, capacity_ideal_min, capacity_ideal_max, capacity_max FROM venues WHERE id = ?', [$venue->id()]);
        self::assertIsArray($row);

        return $row;
    }

    private function auditRows(Venue $venue): int
    {
        return (int) $this->connection->fetchOne("SELECT COUNT(*) FROM admin_audit_log WHERE subject_type = 'venue' AND subject_id = ?", [(string) $venue->number()]);
    }

    private function url(Venue $venue): string
    {
        return '/konto/locations/'.$venue->number();
    }

    private function purger(): RecordingHttpCachePurger
    {
        $purger = self::getContainer()->get(RecordingHttpCachePurger::class);
        self::assertInstanceOf(RecordingHttpCachePurger::class, $purger);

        return $purger;
    }
}
