<?php

declare(strict_types=1);

namespace App\Tests\Application\Cms;

use App\Admin\ValueObject\AdminRole;
use App\Tests\Support\Admin\AdminSession;
use App\Tests\Support\Venues\DetailVenues;
use App\Venues\Command\ChangeVenueRegions;
use App\Venues\Entity\Venue;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\DomCrawler\Form;
use Zenstruck\Foundry\Test\Factories;

/**
 * The card "Regionen" (#60, D6): staff see the venue's regions with their source, state a region by hand, and
 * set and lock the primary region. A save is audited but never stamps `cms_edited_at` (no import can overwrite
 * a region), and it does not move the venue's stale token.
 */
final class VenueRegionsCardTest extends WebTestCase
{
    use AdminSession;
    use Factories;

    public function test_the_card_lists_the_regions_with_their_source(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = $this->venueInSchwyz();

        $crawler = $this->editor($venue);

        self::assertSame('Regionen', $crawler->filter('#venue-card-regions')->text());
        $card = $crawler->filter('#regionen')->text();
        self::assertStringContainsString('Schwyz', $card);
        self::assertStringContainsString('Vierwaldstättersee', $card);
        self::assertStringContainsString('automatisch', $card);
        self::assertStringContainsString('Hauptregion', $card);
        self::assertSame(
            ['Schwyz Teilgebiet automatisch Hauptregion', 'Vierwaldstättersee Region automatisch'],
            $crawler->filter('#regionen .venue-card__regions > li')->each(static fn (Crawler $row): string => $row->text()),
        );
        // An unlocked primary is the proposal (#69, D6): no option is marked, so the placeholder shows.
        self::assertCount(0, $crawler->filter('#venue_regions_primary option[selected]'));
        self::assertSame('Automatisch (Vorschlag)', $crawler->filter('#venue_regions_primary option[value=""]')->text());
        self::assertNull($crawler->filter('#venue_regions_primaryLocked')->attr('checked'));
        $chips = $crawler->filter('#venue_regions_stated label')->each(static fn (Crawler $label): string => $label->text());
        self::assertContains('Emmental', $chips);
        self::assertContains('Vierwaldstättersee', $chips);
        self::assertNotContains('Schwyz', $chips);
    }

    public function test_a_venue_without_regions_shows_the_hint(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = DetailVenues::inCantonOnly(cantonCode: 'sz');

        $crawler = $this->editor($venue);

        self::assertCount(0, $crawler->filter('#regionen .venue-card__regions'));
        self::assertStringContainsString('Noch keine Region', $crawler->filter('#regionen')->text());
    }

    public function test_stating_a_region_saves_and_audits_without_a_cms_stamp(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = $this->venueInSchwyz();

        $form = $this->form($venue);
        $this->chip($form, $this->regionId('emmental'))->tick();
        $this->client->submit($form);

        self::assertResponseRedirects($this->url($venue).'#regionen');
        self::assertSame(
            ['emmental' => 'stated', 'schwyz' => 'rule', 'vierwaldstaettersee' => 'rule', 'zentralschweiz' => 'rule'],
            $this->connection->fetchAllKeyValue('SELECT r.slug, vr.source FROM venue_regions vr JOIN regions r ON r.id = vr.region_id WHERE vr.venue_id = ? ORDER BY r.slug', [$venue->id()]),
        );
        self::assertSame('schwyz', $this->primary($venue)['slug']);
        $audit = $this->connection->fetchAllAssociative("SELECT command, changes FROM admin_audit_log WHERE subject_type = 'venue' AND subject_id = ?", [(string) $venue->number()]);
        self::assertCount(1, $audit);
        self::assertSame(ChangeVenueRegions::class, $audit[0]['command']);
        self::assertSame(['changed' => ['stated']], json_decode((string) $audit[0]['changes'], true));
        self::assertNull($this->connection->fetchOne('SELECT cms_edited_at FROM venues WHERE id = ?', [$venue->id()]));

        $crawler = $this->client->followRedirect();
        self::assertSame('«Regionen» gespeichert.', $crawler->filter('.toast')->text());
        self::assertStringContainsString('Emmental Teilgebiet angegeben', $crawler->filter('#regionen .venue-card__regions')->text());
        self::assertStringContainsString('hat die Regionen geändert', $crawler->filter('section[aria-labelledby="venue-history"]')->text());
    }

    public function test_setting_and_locking_the_primary(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = $this->venueInSchwyz();

        $form = $this->form($venue);
        $this->choice($form, 'primary')->select($this->regionId('vierwaldstaettersee'));
        $this->choice($form, 'primaryLocked')->tick();
        $this->client->submit($form);

        self::assertResponseRedirects($this->url($venue).'#regionen');
        self::assertSame(['slug' => 'vierwaldstaettersee', 'primary_locked' => true], $this->primary($venue));
        self::assertFalse($this->connection->fetchOne("SELECT vr.is_primary FROM venue_regions vr JOIN regions r ON r.id = vr.region_id WHERE vr.venue_id = ? AND r.slug = 'schwyz'", [$venue->id()]));

        $crawler = $this->client->followRedirect();
        self::assertStringContainsString('Vierwaldstättersee Region automatisch Hauptregion gesperrt', $crawler->filter('#regionen .venue-card__regions')->text());
        self::assertSame('checked', $crawler->filter('#venue_regions_primaryLocked')->attr('checked'));
    }

    public function test_a_lock_without_a_primary_is_a_422(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = $this->venueInSchwyz();

        $form = $this->form($venue);
        $this->choice($form, 'primary')->select('');
        $this->choice($form, 'primaryLocked')->tick();
        $crawler = $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Zum Sperren bitte eine Hauptregion wählen', $crawler->filter('#regionen')->text());
        self::assertSame(['slug' => 'schwyz', 'primary_locked' => false], $this->primary($venue));
        self::assertSame(0, (int) $this->connection->fetchOne("SELECT COUNT(*) FROM admin_audit_log WHERE subject_type = 'venue' AND subject_id = ?", [(string) $venue->number()]));
    }

    /**
     * #69 (research D6): a stated region that is the primary but not locked can be unticked; the primary falls
     * back to the proposal instead of the save being refused.
     */
    public function test_a_stated_unlocked_primary_can_be_unticked(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = DetailVenues::inCantonOnly(cantonCode: 'sz');
        $this->connection->executeStatement(
            "INSERT INTO venue_regions (venue_id, region_id, source, is_primary) SELECT :venue, id, 'rule', false FROM regions WHERE slug IN ('schwyz', 'vierwaldstaettersee')",
            ['venue' => $venue->id()],
        );
        $this->connection->executeStatement(
            "INSERT INTO venue_regions (venue_id, region_id, source, is_primary, primary_locked) SELECT :venue, id, 'stated', true, false FROM regions WHERE slug = 'emmental'",
            ['venue' => $venue->id()],
        );

        $form = $this->form($venue);
        $this->chip($form, $this->regionId('emmental'))->untick();
        $this->client->submit($form);

        self::assertResponseRedirects($this->url($venue).'#regionen');
        self::assertSame(
            ['schwyz' => 'rule', 'vierwaldstaettersee' => 'rule', 'zentralschweiz' => 'rule'],
            $this->connection->fetchAllKeyValue('SELECT r.slug, vr.source FROM venue_regions vr JOIN regions r ON r.id = vr.region_id WHERE vr.venue_id = ? ORDER BY r.slug', [$venue->id()]),
        );
        self::assertSame(['slug' => 'schwyz', 'primary_locked' => false], $this->primary($venue));
    }

    public function test_a_stale_save_is_a_409(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = $this->venueInSchwyz();

        $form = $this->form($venue);
        // A regions save does not move the token, so another write does: what any other card's save leaves behind.
        $this->connection->executeStatement("UPDATE venues SET updated_at = updated_at + INTERVAL '1 hour' WHERE id = ?", [$venue->id()]);
        $emmental = $this->regionId('emmental');
        $this->chip($form, $emmental)->tick();
        $crawler = $this->client->submit($form);

        self::assertResponseStatusCodeSame(409);
        self::assertCount(1, $crawler->filter('#regionen .venue-card__stale'));
        self::assertSame('checked', $crawler->filter('#regionen input[type="checkbox"][value="'.$emmental.'"]')->attr('checked'));
        self::assertSame(2, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM venue_regions WHERE venue_id = ?', [$venue->id()]));
    }

    public function test_the_card_is_for_staff_only(): void
    {
        $venue = DetailVenues::inCantonOnly(cantonCode: 'sz');

        $this->client->request('POST', $this->url($venue).'/regionen');

        self::assertResponseRedirects('/admin/login');
    }

    /**
     * A venue in the canton of Schwyz with the two rows its place gives by rule, `schwyz` the primary.
     */
    private function venueInSchwyz(): Venue
    {
        $venue = DetailVenues::inCantonOnly(cantonCode: 'sz');
        $this->connection->executeStatement(
            "INSERT INTO venue_regions (venue_id, region_id, source, is_primary) SELECT :venue, id, 'rule', slug = 'schwyz' FROM regions WHERE slug IN ('schwyz', 'vierwaldstaettersee')",
            ['venue' => $venue->id()],
        );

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

    private function url(Venue $venue): string
    {
        return '/admin/locations/'.$venue->number();
    }

    private function editor(Venue $venue): Crawler
    {
        $crawler = $this->client->request('GET', $this->url($venue));
        self::assertResponseIsSuccessful();

        return $crawler;
    }

    private function form(Venue $venue): Form
    {
        return $this->editor($venue)->filter('form[name="venue_regions"]')->form();
    }

    private function choice(Form $form, string $field): ChoiceFormField
    {
        $choice = $form['venue_regions['.$field.']'];
        self::assertInstanceOf(ChoiceFormField::class, $choice);

        return $choice;
    }

    /**
     * The chip of one region in "See / Gegend".
     */
    private function chip(Form $form, string $regionId): ChoiceFormField
    {
        $chips = $form['venue_regions[stated]'];
        self::assertIsArray($chips);
        foreach ($chips as $chip) {
            self::assertInstanceOf(ChoiceFormField::class, $chip);
            if (\in_array($regionId, $chip->availableOptionValues(), true)) {
                return $chip;
            }
        }
        self::fail('No chip for the region '.$regionId.'.');
    }
}
