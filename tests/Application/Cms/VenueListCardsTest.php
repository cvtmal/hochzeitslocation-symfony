<?php

declare(strict_types=1);

namespace App\Tests\Application\Cms;

use App\Admin\ValueObject\AdminRole;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Admin\AdminSession;
use App\Tests\Support\Http\RecordingHttpCachePurger;
use App\Tests\Support\Venues\DetailVenues;
use App\Venues\Command\ChangeVenuePartners;
use App\Venues\Command\ChangeVenueWeddingPackages;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\Package;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Zenstruck\Foundry\Test\Factories;

/**
 * The list cards "Hochzeitspakete" and "Partner-Dienstleister" (#70, R-12, R-13): fixed rows, the stored ones in
 * position order and then blank ones; a filled blank row adds, the position numbers reorder, "entfernen" removes,
 * and a save replaces the whole list with positions 1…n. The card says how many rows the package shows, marks the
 * rows beyond that, and stores every row (S19).
 */
final class VenueListCardsTest extends WebTestCase
{
    use AdminSession;
    use Factories;
    use ImportsTownDataset;

    public function test_packages_are_added_through_blank_rows_then_reordered_and_removed(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = $this->venue(Package::Premium);

        $crawler = $this->editor($venue);
        self::assertCount(3, $crawler->filter('#hochzeitspakete fieldset.venue-card__row'));
        self::assertSame(['1', '2', '3'], $crawler->filter('#hochzeitspakete input[name$="[position]"]')->extract(['value']));

        $this->save($venue, 'venue_wedding_packages', [
            'rows][0][title' => 'Ganztag',
            'rows][0][price' => '185',
            'rows][0][priceUnit' => 'per_guest',
            'rows][0][minGuests' => '40',
            'rows][0][content' => "Apéro\r\nMenü",
            'rows][1][title' => 'Abendpaket',
            'rows][1][price' => '12500',
            'rows][1][priceUnit' => 'flat',
            'rows][2][title' => 'Brunch',
            'rows][2][price' => '65',
            'rows][2][priceUnit' => 'per_guest',
        ]);

        self::assertResponseRedirects($this->url($venue).'#hochzeitspakete');
        self::assertSame([
            [1, 'Ganztag', 18500, 'per_guest', "Apéro\nMenü", 40],
            [2, 'Abendpaket', 1250000, 'flat', null, null],
            [3, 'Brunch', 6500, 'per_guest', null, null],
        ], $this->packages($venue));
        self::assertSame(ChangeVenueWeddingPackages::class, $this->connection->fetchOne("SELECT command FROM admin_audit_log WHERE subject_type = 'venue' AND subject_id = ?", [(string) $venue->number()]));
        self::assertSame([$venue->number()], $this->purger()->venues);
        self::assertSame(0, $this->purger()->listings);

        $crawler = $this->client->followRedirect();
        self::assertSame('«Hochzeitspakete» gespeichert.', $crawler->filter('.toast')->text());
        self::assertCount(6, $crawler->filter('#hochzeitspakete fieldset.venue-card__row'));
        self::assertSame(['Ganztag', 'Abendpaket', 'Brunch', '', '', ''], array_map(static fn (?string $value): string => (string) $value, $crawler->filter('#hochzeitspakete input[name$="[title]"]')->extract(['value'])));
        self::assertStringContainsString('hat die Hochzeitspakete geändert', $crawler->filter('section[aria-labelledby="venue-history"]')->text());

        // Ganztag to the end, Brunch to the front, Abendpaket removed.
        $this->save($venue, 'venue_wedding_packages', ['rows][0][position' => '9', 'rows][2][position' => '1'], ['rows][1][remove']);

        self::assertResponseRedirects($this->url($venue).'#hochzeitspakete');
        self::assertSame([
            [1, 'Brunch', 6500, 'per_guest', null, null],
            [2, 'Ganztag', 18500, 'per_guest', "Apéro\nMenü", 40],
        ], $this->packages($venue));
    }

    public function test_a_partly_filled_package_row_is_a_422_on_that_row(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = $this->venue(Package::Premium);

        $crawler = $this->save($venue, 'venue_wedding_packages', ['rows][1][title' => 'Ganztag']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('true', $crawler->filter('#venue_wedding_packages_rows_1_price')->attr('aria-invalid'));
        self::assertNull($crawler->filter('#venue_wedding_packages_rows_1_title')->attr('aria-invalid'));
        self::assertNull($crawler->filter('#venue_wedding_packages_rows_0_price')->attr('aria-invalid'));
        $card = $crawler->filter('#hochzeitspakete')->text();
        self::assertStringContainsString('Bitte einen Preis eingeben.', $card);
        self::assertStringContainsString('Bitte wählen, wofür der Preis gilt.', $card);
        self::assertSame('Ganztag', $crawler->filter('#venue_wedding_packages_rows_1_title')->attr('value'));
        self::assertSame([], $this->packages($venue));
        self::assertSame([], $this->purger()->venues);
    }

    public function test_a_standard_venue_shows_one_package_marks_the_second_and_stores_both(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = $this->venue(Package::Standard);

        $this->save($venue, 'venue_wedding_packages', [
            'rows][0][title' => 'Ganztag',
            'rows][0][price' => '185',
            'rows][0][priceUnit' => 'per_guest',
            'rows][1][title' => 'Abendpaket',
            'rows][1][price' => '12500',
            'rows][1][priceUnit' => 'flat',
        ]);

        self::assertResponseRedirects($this->url($venue).'#hochzeitspakete');
        self::assertSame(['Ganztag', 'Abendpaket'], array_column($this->packages($venue), 1));

        $card = $this->client->followRedirect()->filter('#hochzeitspakete');
        self::assertSame(
            ['Im Paket Standard ist nur das erste Hochzeitspaket im Profil sichtbar. Die anderen bleiben gespeichert.'],
            $card->filter('.venue-card__hint')->each(static fn (Crawler $hint): string => $hint->text()),
        );
        $legends = $card->filter('fieldset.venue-card__row > legend');
        self::assertSame('Paket 1', $legends->eq(0)->text());
        self::assertCount(0, $legends->eq(0)->filter('.pill'));
        self::assertSame('Paket 2 im Profil verborgen', $legends->eq(1)->text());
        self::assertSame('im Profil verborgen', $legends->eq(1)->filter('.pill')->text());
    }

    public function test_a_premium_venue_shows_no_package_notice_and_marks_no_row(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = DetailVenues::withPricesAndLists($this->em(), $this->venue(Package::Premium));

        $card = $this->editor($venue)->filter('#hochzeitspakete');

        self::assertCount(0, $card->filter('.venue-card__hint'));
        self::assertCount(0, $card->filter('.pill'));
        self::assertSame(['Ganztag', 'Abendpaket', '', '', ''], array_map(static fn (?string $value): string => (string) $value, $card->filter('input[name$="[title]"]')->extract(['value'])));
    }

    public function test_a_gratis_venue_shows_the_notices_of_both_lists(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = DetailVenues::withPricesAndLists($this->em(), $this->venue(Package::Free));

        $crawler = $this->editor($venue);

        self::assertSame(
            ['Im Paket Gratis sind keine Partner-Dienstleister im Profil sichtbar. Gespeichert bleiben sie trotzdem.'],
            $crawler->filter('#partner .venue-card__hint')->each(static fn (Crawler $hint): string => $hint->text()),
        );
        self::assertSame(
            ['Im Paket Gratis sind keine Hochzeitspakete im Profil sichtbar. Gespeichert bleiben sie trotzdem.'],
            $crawler->filter('#hochzeitspakete .venue-card__hint')->each(static fn (Crawler $hint): string => $hint->text()),
        );
        self::assertSame('im Profil verborgen', $crawler->filter('#partner fieldset.venue-card__row')->eq(0)->filter('legend .pill')->text());
    }

    public function test_a_standard_venue_shows_three_partners_and_marks_the_fourth(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = $this->venue(Package::Standard);

        $crawler = $this->editor($venue);

        self::assertSame(
            ['Im Paket Standard sind nur die ersten 3 Partner-Dienstleister im Profil sichtbar. Die anderen bleiben gespeichert.'],
            $crawler->filter('#partner .venue-card__hint')->each(static fn (Crawler $hint): string => $hint->text()),
        );
        $rows = $crawler->filter('#partner fieldset.venue-card__row');
        self::assertCount(3, $rows);
        self::assertCount(0, $rows->filter('.pill'));

        $this->save($venue, 'venue_partners', [
            'rows][0][category' => 'dj', 'rows][0][name' => 'DJ Beat',
            'rows][1][category' => 'photography', 'rows][1][name' => 'Foto Muster',
            'rows][2][category' => 'officiant', 'rows][2][name' => 'Traurednerin Muster',
        ]);
        self::assertResponseRedirects($this->url($venue).'#partner');
        $rows = $this->client->followRedirect()->filter('#partner fieldset.venue-card__row');

        self::assertCount(6, $rows);
        self::assertSame([false, false, false, true, true, true], $rows->each(static fn (Crawler $row): bool => 1 === $row->filter('legend .pill')->count()));
    }

    public function test_partners_are_stored_in_order_with_their_websites(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = $this->venue(Package::Premium);

        $this->save($venue, 'venue_partners', [
            'rows][0][position' => '2', 'rows][0][category' => 'dj', 'rows][0][name' => 'DJ Beat',
            'rows][1][position' => '1', 'rows][1][category' => 'photography', 'rows][1][name' => 'Foto Muster', 'rows][1][website' => 'foto.example',
        ]);

        self::assertResponseRedirects($this->url($venue).'#partner');
        self::assertSame(
            [[1, 'photography', 'Foto Muster', 'https://foto.example'], [2, 'dj', 'DJ Beat', null]],
            $this->connection->fetchAllNumeric('SELECT position, category, name, website FROM venue_partners WHERE venue_id = ? ORDER BY position', [$venue->id()]),
        );
        self::assertSame(ChangeVenuePartners::class, $this->connection->fetchOne("SELECT command FROM admin_audit_log WHERE subject_type = 'venue' AND subject_id = ?", [(string) $venue->number()]));
        $crawler = $this->client->followRedirect();
        self::assertSame('«Partner-Dienstleister» gespeichert.', $crawler->filter('.toast')->text());
        self::assertSame('photography', $crawler->filter('#venue_partners_rows_0_category option[selected]')->attr('value'));
    }

    public function test_a_partner_website_without_http_is_a_field_error(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = $this->venue(Package::Premium);

        $crawler = $this->save($venue, 'venue_partners', ['rows][0][category' => 'dj', 'rows][0][name' => 'DJ Beat', 'rows][0][website' => 'ftp://dj.example']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('true', $crawler->filter('#venue_partners_rows_0_website')->attr('aria-invalid'));
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM venue_partners WHERE venue_id = ?', [$venue->id()]));
    }

    public function test_a_partly_filled_partner_row_is_a_422_on_that_row(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = $this->venue(Package::Premium);

        $crawler = $this->save($venue, 'venue_partners', ['rows][0][name' => 'DJ Beat']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('true', $crawler->filter('#venue_partners_rows_0_category')->attr('aria-invalid'));
        self::assertStringContainsString('Bitte eine Kategorie wählen.', $crawler->filter('#partner')->text());
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM venue_partners WHERE venue_id = ?', [$venue->id()]));
    }

    public function test_a_stale_save_is_a_409(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = $this->venue(Package::Premium);

        $form = $this->editor($venue)->filter('form[name="venue_partners"]')->form();
        $this->connection->executeStatement("UPDATE venues SET updated_at = updated_at + INTERVAL '1 hour' WHERE id = ?", [$venue->id()]);
        $crawler = $this->client->submit($form, ['venue_partners[rows][0][category]' => 'dj', 'venue_partners[rows][0][name]' => 'DJ Beat']);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('DJ Beat', $crawler->filter('#venue_partners_rows_0_name')->attr('value'));
        self::assertCount(1, $crawler->filter('#partner .venue-card__stale'));
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM venue_partners WHERE venue_id = ?', [$venue->id()]));
    }

    private function venue(Package $package): Venue
    {
        $venue = DetailVenues::minimal();
        $venue->changePackage($package, null);
        $this->em()->flush();

        return $venue;
    }

    /**
     * @return list<list<mixed>>
     */
    private function packages(Venue $venue): array
    {
        return $this->connection->fetchAllNumeric('SELECT position, title, price_rappen, price_unit, content, min_guests FROM venue_wedding_packages WHERE venue_id = ? ORDER BY position', [$venue->id()]);
    }

    private function em(): EntityManagerInterface
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);

        return $em;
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

    /**
     * Opens the editor, fills the named fields of one card's form and submits it, as a browser would.
     *
     * @param array<string, string> $values field paths below the form name, `rows][0][title` for a row's field
     * @param list<string>          $ticks  checkboxes to tick, as paths
     */
    private function save(Venue $venue, string $formName, array $values, array $ticks = []): Crawler
    {
        $form = $this->editor($venue)->filter('form[name="'.$formName.'"]')->form();
        foreach ($values as $path => $value) {
            $form[$formName.'['.$path.']'] = $value;
        }
        foreach ($ticks as $path) {
            $box = $form[$formName.'['.$path.']'];
            self::assertInstanceOf(ChoiceFormField::class, $box);
            $box->tick();
        }

        return $this->client->submit($form);
    }

    private function purger(): RecordingHttpCachePurger
    {
        $purger = self::getContainer()->get(RecordingHttpCachePurger::class);
        self::assertInstanceOf(RecordingHttpCachePurger::class, $purger);

        return $purger;
    }
}
