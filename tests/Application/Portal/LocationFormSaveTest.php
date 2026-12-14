<?php

declare(strict_types=1);

namespace App\Tests\Application\Portal;

use App\Factory\PortalVenueAccessFactory;
use App\Portal\Entity\PortalUser;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Portal\PortalSession;
use App\Tests\Support\Venues\DetailVenues;
use App\Venues\Command\ChangeVenueBilling;
use App\Venues\Command\ChangeVenueCapacity;
use App\Venues\Command\ChangeVenueContact;
use App\Venues\Command\ChangeVenueRegions;
use App\Venues\Command\ChangeVenueTerms;
use App\Venues\Command\ChangeVenueTexts;
use App\Venues\Command\RelocateVenue;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\VenueKind;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Test\Factories;

/**
 * /konto's one form (#86, R-44): several cards in one POST, each through its own command in page order, validation
 * first, a stop at the first refusal, and a re-render that keeps every card's input.
 */
final class LocationFormSaveTest extends WebTestCase
{
    use Factories;
    use ImportsTownDataset;
    use PortalSession;

    private const string NEW_SUMMARY = 'Ein neuer Kurztext.';

    /**
     * Done-when 1: a manager changes fields in three areas and saves once.
     */
    public function test_three_cards_changed_in_one_post_are_all_saved(): void
    {
        $venue = $this->managedVenue();

        $this->postPage($venue, [
            'venue_capacity' => ['capacityMax' => '95'],
            'venue_terms' => ['setting' => ['lake']],
            'venue_contact' => ['contactPerson' => 'Anna Muster'],
        ]);

        self::assertResponseRedirects($this->url($venue));
        self::assertSame([ChangeVenueCapacity::class, ChangeVenueTerms::class, ChangeVenueContact::class], $this->auditCommands($venue));
        self::assertSame([95, 'Anna Muster'], $this->connection->fetchNumeric('SELECT capacity_max, contact_person FROM venues WHERE id = ?', [$venue->id()]));
        self::assertSame(['lake'], $this->terms($venue, 'setting'));
        $crawler = $this->client->followRedirect();
        self::assertSame('Gespeichert: Grunddaten, Merkmale, Kontakt.', $crawler->filter('.toast')->text());
    }

    /**
     * P-4: every command after the first moves the stale token; the next card takes the fresh one, so none of the
     * three is refused as stale.
     */
    public function test_the_second_and_third_card_of_one_save_are_not_stale(): void
    {
        $venue = $this->managedVenue();

        $this->postPage($venue, [
            'venue_address' => ['street' => 'Seeweg 3'],
            'venue_texts' => ['texts' => ['de' => ['summary' => self::NEW_SUMMARY]]],
            'venue_billing' => ['legalName' => 'Muster AG'],
        ]);

        self::assertResponseRedirects($this->url($venue));
        self::assertSame([RelocateVenue::class, ChangeVenueTexts::class, ChangeVenueBilling::class], $this->auditCommands($venue));
        self::assertSame(['Seeweg 3', 'Muster AG'], $this->connection->fetchNumeric('SELECT street, legal_name FROM venues WHERE id = ?', [$venue->id()]));
        self::assertSame(self::NEW_SUMMARY, $this->summary($venue));
    }

    /**
     * D2: an untouched card is never judged, so stored data that no longer validates blocks nothing.
     */
    public function test_an_untouched_card_with_unreadable_stored_data_does_not_block_a_texts_change(): void
    {
        $venue = $this->managedVenue();
        $this->connection->executeStatement("UPDATE venues SET instagram = 'https://remise.rebhalde' WHERE id = ?", [$venue->id()]);

        $this->postPage($venue, ['venue_texts' => ['texts' => ['de' => ['summary' => self::NEW_SUMMARY]]]]);

        self::assertResponseRedirects($this->url($venue));
        self::assertSame(self::NEW_SUMMARY, $this->summary($venue));
        self::assertSame('https://remise.rebhalde', $this->connection->fetchOne('SELECT instagram FROM venues WHERE id = ?', [$venue->id()]));
        self::assertSame([ChangeVenueTexts::class], $this->auditCommands($venue));
    }

    /**
     * P-3: one invalid card stops the save before any command, and the page keeps the other cards' input.
     */
    public function test_an_invalid_card_dispatches_nothing_and_keeps_the_input_of_every_card(): void
    {
        $venue = $this->managedVenue();

        $crawler = $this->postPage($venue, [
            'venue_capacity' => ['capacityMax' => '0'],
            'venue_texts' => ['texts' => ['de' => ['summary' => self::NEW_SUMMARY]]],
            'venue_contact' => ['contactPerson' => 'Anna Muster'],
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame([], $this->auditCommands($venue));
        self::assertSame('true', $crawler->filter('#venue_capacity_capacityMax')->attr('aria-invalid'));
        self::assertSame('0', $crawler->filter('#venue_capacity_capacityMax')->attr('value'));
        self::assertSame(self::NEW_SUMMARY, $crawler->filter('#venue_texts_texts_de_summary')->text());
        self::assertSame('Anna Muster', $crawler->filter('#venue_contact_contactPerson')->attr('value'));
        self::assertCount(1, $crawler->filter('form#location-form[data-dirty]'));
        self::assertCount(0, $crawler->filter('#location-form .save-bar__notice'), 'nothing was saved, so no partial notice');
        // The save bar is the form's last child; it links the refused card and nothing else.
        self::assertCount(1, $crawler->filter('form#location-form > .save-bar:last-child button[type="submit"]:not([name])'));
        self::assertSame(['#gaeste'], $crawler->filter('.save-bar__error-list a')->each(static fn (Crawler $link): ?string => $link->attr('href')));
        self::assertSame('Grunddaten', $crawler->filter('.save-bar a[href="#gaeste"]')->text());
        self::assertSame('Ungespeicherte Änderungen', $crawler->filter('.save-bar__dirty')->text());
        self::assertSame([null, 'Ein kleines Gartenhaus.'], [$this->connection->fetchOne('SELECT contact_person FROM venues WHERE id = ?', [$venue->id()]), $this->summary($venue)]);
    }

    /**
     * S20: the manager's Regionen card sends the stated regions; staff's locked primary comes back unchanged.
     */
    public function test_a_staff_locked_primary_survives_a_managers_stated_regions_save(): void
    {
        $venue = $this->venueInSchwyz(locked: true);

        $this->postPage($venue, ['venue_regions' => ['stated' => [$this->regionId('emmental')]]]);

        self::assertResponseRedirects($this->url($venue));
        self::assertSame(['slug' => 'schwyz', 'primary_locked' => true], $this->primary($venue));
        self::assertSame('stated', $this->connection->fetchOne("SELECT vr.source FROM venue_regions vr JOIN regions r ON r.id = vr.region_id WHERE vr.venue_id = ? AND r.slug = 'emmental'", [$venue->id()]));
        self::assertSame([ChangeVenueRegions::class], $this->auditCommands($venue));
    }

    /**
     * A region that cannot be stated is no chip of the card, so the form refuses it with the change it came with.
     */
    public function test_a_region_that_cannot_be_stated_is_refused_on_the_regions_card(): void
    {
        $venue = $this->venueInSchwyz(locked: false);

        $crawler = $this->postPage($venue, ['venue_regions' => ['stated' => [$this->regionId('emmental'), $this->regionId('zuerich')]]]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertCount(1, $crawler->filter('#regionen .field__error'));
        self::assertSame([], $this->auditCommands($venue));
        self::assertSame(0, (int) $this->connection->fetchOne("SELECT COUNT(*) FROM venue_regions WHERE venue_id = ? AND source = 'stated'", [$venue->id()]));
    }

    /**
     * Re-check point 3: the move drops staff's locked primary (Schwyz is no candidate in Meilen), and the Regionen
     * card of the same save takes the primary as the move left it instead of sending back the old one.
     */
    public function test_a_move_that_drops_the_locked_primary_and_a_stated_region_save_together(): void
    {
        $venue = $this->venueInSchwyz(locked: true);

        $this->postPage($venue, [
            // What the pin map writes after the town was picked.
            'venue_address' => ['town' => '8706 Meilen', 'lat' => '47.2696', 'lng' => '8.6437'],
            'venue_regions' => ['stated' => [$this->regionId('emmental')]],
        ]);

        self::assertResponseRedirects($this->url($venue));
        self::assertSame('8706', $this->connection->fetchOne('SELECT t.zip FROM venues v JOIN towns t ON t.id = v.town_id WHERE v.id = ?', [$venue->id()]));
        self::assertSame('stated', $this->connection->fetchOne("SELECT vr.source FROM venue_regions vr JOIN regions r ON r.id = vr.region_id WHERE vr.venue_id = ? AND r.slug = 'emmental'", [$venue->id()]));
        self::assertFalse($this->connection->fetchOne("SELECT COUNT(*) > 0 FROM venue_regions vr JOIN regions r ON r.id = vr.region_id WHERE vr.venue_id = ? AND r.slug = 'schwyz'", [$venue->id()]));
        self::assertFalse((bool) $this->connection->fetchOne('SELECT COALESCE(bool_or(primary_locked), false) FROM venue_regions WHERE venue_id = ?', [$venue->id()]));
        $commands = $this->auditCommands($venue);
        self::assertContains(RelocateVenue::class, $commands);
        self::assertSame(ChangeVenueRegions::class, end($commands));
    }

    /**
     * P-4: a handler's refusal stops the save; what went through before stays, and the page names both. The
     * second Meilen makes the town ambiguous, and a manager's address card has no canton to settle it.
     */
    public function test_a_refusal_in_a_later_card_keeps_the_earlier_save_and_names_both(): void
    {
        $venue = $this->managedVenue();
        $this->connection->executeStatement("INSERT INTO towns (id, canton_code, zip, name, slug, bfs_number, lat, lng, population) VALUES ('019a0000-0000-7000-8000-00000000a001', 'sz', '8706', 'Meilen', 'meilen-sz', 99001, 47.1, 8.7, 10)");
        $this->connection->executeStatement("INSERT INTO town_zips (zip, town_id) VALUES ('8706', '019a0000-0000-7000-8000-00000000a001')");

        $crawler = $this->postPage($venue, [
            'venue_capacity' => ['capacityMax' => '95'],
            'venue_address' => ['town' => '8706 Meilen'],
            'venue_contact' => ['contactPerson' => 'Anna Muster'],
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame([ChangeVenueCapacity::class], $this->auditCommands($venue));
        self::assertSame([95, null], $this->connection->fetchNumeric('SELECT capacity_max, contact_person FROM venues WHERE id = ?', [$venue->id()]));
        self::assertSame(
            'Gespeichert: Grunddaten. Nicht gespeichert: Adresse & Lage, Kontakt – bitte prüfe die markierten Angaben.',
            $crawler->filter('#location-form .save-bar__notice[role="alert"]')->text(),
        );
        self::assertSame(['#adresse'], $crawler->filter('.save-bar__error-list a')->each(static fn (Crawler $link): ?string => $link->attr('href')));
        self::assertCount(1, $crawler->filter('#adresse .field__error, #adresse .form-error'));
        self::assertSame('8706 Meilen', $crawler->filter('[name="venue_address[town]"]')->attr('value'));
        self::assertSame('Anna Muster', $crawler->filter('#venue_contact_contactPerson')->attr('value'));
        self::assertSame('95', $crawler->filter('#venue_capacity_capacityMax')->attr('value'));
        // The cards that were not saved carry the token the saved card left, so the next save is not stale.
        $token = $this->connection->fetchOne('SELECT EXTRACT(EPOCH FROM updated_at)::bigint::text FROM venues WHERE id = ?', [$venue->id()]);
        self::assertSame($token, $crawler->filter('[name="venue_contact[loadedAt]"]')->attr('value'));
        self::assertSame($token, $crawler->filter('[name="venue_address[loadedAt]"]')->attr('value'));
    }

    /**
     * P-6: «Ortsmitte übernehmen» submits the whole page, so the other touched cards save along.
     */
    public function test_the_town_centre_button_saves_the_other_touched_cards_too(): void
    {
        $venue = $this->managedVenue();

        $this->postPage($venue, [
            'venue_address' => ['useTownCentre' => ''],
            'venue_texts' => ['texts' => ['de' => ['summary' => self::NEW_SUMMARY]]],
        ]);

        self::assertResponseRedirects($this->url($venue));
        self::assertSame([RelocateVenue::class, ChangeVenueTexts::class], $this->auditCommands($venue));
        self::assertSame(self::NEW_SUMMARY, $this->summary($venue));
    }

    /**
     * Done-when 3 (R-48): the percent rises when a named field is filled, and the field leaves the list.
     */
    public function test_filling_stil_raises_the_completeness_and_drops_it_from_the_list(): void
    {
        $venue = $this->managedVenue();
        $crawler = $this->client->request('GET', $this->url($venue));
        $before = $this->completeness($crawler);
        self::assertContains('Stil', array_keys($before['missing']));
        self::assertSame('#merkmale', $before['missing']['Stil']);
        self::assertSame($this->url($venue).'/fotos', $before['missing']['Fotos'] ?? null);
        $style = $crawler->filter('input[name="venue_terms[style][]"]')->first()->attr('value');
        self::assertIsString($style);

        $this->postPage($venue, ['venue_terms' => ['style' => [$style]]]);

        self::assertResponseRedirects($this->url($venue));
        self::assertSame([$style], $this->terms($venue, 'style'));
        $after = $this->completeness($this->client->request('GET', $this->url($venue)));
        self::assertGreaterThan($before['percent'], $after['percent']);
        self::assertNotContains('Stil', array_keys($after['missing']));
        self::assertSame(array_values(array_diff(array_keys($before['missing']), ['Stil'])), array_keys($after['missing']));
    }

    /**
     * What a browser sends for the page's form, with `$fields` over it: every card is submitted.
     *
     * @param array<string, array<string, mixed>> $fields card form name → fields
     */
    private function postPage(Venue $venue, array $fields): Crawler
    {
        $crawler = $this->client->request('GET', $this->url($venue));
        $form = $crawler->filter('form#location-form')->form();
        $values = $form->getPhpValues();
        foreach ($fields as $name => $cardFields) {
            self::assertArrayHasKey($name, $values);
            self::assertIsArray($values[$name]);
            $values[$name] = array_replace($values[$name], $cardFields);
        }

        return $this->client->request('POST', $form->getUri(), $values);
    }

    /**
     * The completeness card: the percent of «Profil zu P % vollständig» and the missing items, label → href.
     *
     * @return array{percent: int, missing: array<string, ?string>}
     */
    private function completeness(Crawler $crawler): array
    {
        $card = $crawler->filter('#vollstaendigkeit');
        self::assertCount(1, $card);
        $label = $card->filter('.progress__label')->text();
        self::assertSame(1, preg_match('/^Profil zu (\d+) % vollständig$/u', $label, $match), $label);
        $percent = $match[1] ?? null;
        self::assertIsString($percent);
        self::assertSame($percent, $card->filter('progress')->attr('value'));
        $missing = [];
        foreach ($card->filter('li a') as $link) {
            \assert($link instanceof \DOMElement);
            $missing[trim($link->textContent)] = $link->getAttribute('href');
        }

        return ['percent' => (int) $percent, 'missing' => $missing];
    }

    private function managedVenue(?PortalUser $manager = null): Venue
    {
        // Published with a Haupt-Art: without one the Merkmale card saves nothing (#59).
        $venue = DetailVenues::minimal(mainKind: VenueKind::Hall);
        PortalVenueAccessFactory::new()->active()->create(['user' => $manager ?? $this->logInAsManager(), 'venue' => $venue]);

        return $venue;
    }

    /**
     * A venue in the canton of Schwyz with the two rows its place gives by rule, `schwyz` the primary.
     */
    private function venueInSchwyz(bool $locked): Venue
    {
        $venue = DetailVenues::inCantonOnly(cantonCode: 'sz');
        $this->connection->executeStatement(
            "INSERT INTO venue_regions (venue_id, region_id, source, is_primary, primary_locked) SELECT :venue, id, 'rule', slug = 'schwyz', slug = 'schwyz' AND :locked FROM regions WHERE slug IN ('schwyz', 'vierwaldstaettersee')",
            ['venue' => $venue->id(), 'locked' => $locked ? 'true' : 'false'],
        );
        PortalVenueAccessFactory::new()->active()->create(['user' => $this->logInAsManager(), 'venue' => $venue]);

        return $venue;
    }

    private function regionId(string $slug): string
    {
        $id = $this->connection->fetchOne('SELECT id FROM regions WHERE slug = ?', [$slug]);
        self::assertIsString($id);

        return $id;
    }

    /**
     * @return array<string, mixed> the primary row: `slug`, `primary_locked`
     */
    private function primary(Venue $venue): array
    {
        $row = $this->connection->fetchAssociative('SELECT r.slug, vr.primary_locked FROM venue_regions vr JOIN regions r ON r.id = vr.region_id WHERE vr.venue_id = ? AND vr.is_primary', [$venue->id()]);
        self::assertIsArray($row);

        return $row;
    }

    /**
     * @return list<string> the audited commands on the venue, oldest first
     */
    private function auditCommands(Venue $venue): array
    {
        /* @var list<string> */
        return $this->connection->fetchFirstColumn("SELECT command FROM admin_audit_log WHERE subject_type = 'venue' AND subject_id = ? ORDER BY id", [(string) $venue->number()]);
    }

    /**
     * @return list<string>
     */
    private function terms(Venue $venue, string $group): array
    {
        /* @var list<string> */
        return $this->connection->fetchFirstColumn('SELECT term_code FROM venue_terms WHERE venue_id = ? AND term_group = ? ORDER BY term_code', [$venue->id(), $group]);
    }

    private function summary(Venue $venue): mixed
    {
        return $this->connection->fetchOne("SELECT summary FROM venue_translations WHERE venue_id = ? AND locale = 'de'", [$venue->id()]);
    }

    private function url(Venue $venue): string
    {
        return '/konto/locations/'.$venue->number();
    }
}
