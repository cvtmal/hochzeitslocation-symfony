<?php

declare(strict_types=1);

namespace App\Tests\Application\Cms;

use App\Admin\ValueObject\AdminRole;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Admin\AdminSession;
use App\Tests\Support\Http\RecordingHttpCachePurger;
use App\Tests\Support\Venues\DetailVenues;
use App\Venues\Command\ChangeVenuePrices;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\Package;
use App\Venues\ValueObject\PriceLevel;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;

/**
 * The card "Preise" (#70, R-12): prices in whole francs, stored in Rappen, and the Preisniveau, which a Menü-ab
 * price computes and which stays as set by hand while there is none. The card says when the package hides the
 * prices on the profile, and stores them anyway (S19).
 */
final class VenuePricesCardTest extends WebTestCase
{
    use AdminSession;
    use Factories;
    use ImportsTownDataset;

    public function test_a_menu_price_is_stored_in_rappen_sets_the_level_audits_and_purges(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = DetailVenues::minimal();

        $this->save($venue, ['menuFrom' => '150']);

        self::assertResponseRedirects($this->url($venue).'#preise');
        self::assertSame(
            ['menu_from_rappen' => 15000, 'price_level' => 'medium', 'cms_edited' => true],
            $this->connection->fetchAssociative('SELECT menu_from_rappen, price_level, cms_edited_at IS NOT NULL AS cms_edited FROM venues WHERE id = ?', [$venue->id()]),
        );
        self::assertSame([$venue->number()], $this->purger()->venues);
        self::assertSame(1, $this->purger()->listings);
        $audit = $this->connection->fetchAssociative("SELECT command, changes FROM admin_audit_log WHERE subject_type = 'venue' AND subject_id = ?", [(string) $venue->number()]);
        self::assertIsArray($audit);
        self::assertSame(ChangeVenuePrices::class, $audit['command']);
        self::assertSame(['changed' => ['menuFrom']], json_decode((string) $audit['changes'], true));

        $crawler = $this->client->followRedirect();
        self::assertSame('«Preise» gespeichert.', $crawler->filter('.toast')->text());
        self::assertSame('150', $crawler->filter('#venue_prices_menuFrom')->attr('value'));
        self::assertSame('medium', $crawler->filter('#venue_prices_priceLevel input[checked]')->attr('value'));
        self::assertStringContainsString('hat die Preise geändert', $crawler->filter('section[aria-labelledby="venue-history"]')->text());
    }

    public function test_every_price_is_stored_in_rappen_and_shown_in_francs(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = DetailVenues::minimal();

        $this->save($venue, ['roomRentFrom' => '1500', 'roomRentTo' => '4000', 'menuFrom' => '95', 'minimumSpend' => '12000']);

        self::assertResponseRedirects($this->url($venue).'#preise');
        self::assertSame(
            [150000, 400000, 9500, 1200000, 'moderate'],
            $this->connection->fetchNumeric('SELECT room_rent_from_rappen, room_rent_to_rappen, menu_from_rappen, minimum_spend_rappen, price_level FROM venues WHERE id = ?', [$venue->id()]),
        );
        $card = $this->client->followRedirect()->filter('#preise');
        self::assertSame(
            ['1500', '4000', '95', '12000'],
            array_map(static fn (string $field): ?string => $card->filter('#venue_prices_'.$field)->attr('value'), ['roomRentFrom', 'roomRentTo', 'menuFrom', 'minimumSpend']),
        );
    }

    /** #79: «Gebühr für eigenen Caterer», whole francs like the other prices; empty clears it. */
    public function test_the_external_caterer_fee_is_stored_in_rappen_and_cleared(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = DetailVenues::minimal();

        $this->save($venue, ['externalCatererFee' => '400']);

        self::assertResponseRedirects($this->url($venue).'#preise');
        self::assertSame(40000, $this->connection->fetchOne('SELECT external_caterer_fee_rappen FROM venues WHERE id = ?', [$venue->id()]));
        self::assertSame('400', $this->client->followRedirect()->filter('#venue_prices_externalCatererFee')->attr('value'));

        $this->save($venue, ['externalCatererFee' => '']);

        self::assertResponseRedirects($this->url($venue).'#preise');
        self::assertNull($this->connection->fetchOne('SELECT external_caterer_fee_rappen FROM venues WHERE id = ?', [$venue->id()]));
    }

    public function test_a_venue_without_a_menu_price_keeps_its_hand_set_level(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = $this->venue(level: PriceLevel::Exclusive);

        $this->save($venue, ['minimumSpend' => '5000']);

        self::assertResponseRedirects($this->url($venue).'#preise');
        self::assertSame([500000, null, 'exclusive'], $this->connection->fetchNumeric('SELECT minimum_spend_rappen, menu_from_rappen, price_level FROM venues WHERE id = ?', [$venue->id()]));

        $this->save($venue, ['priceLevel' => 'moderate']);

        self::assertResponseRedirects($this->url($venue).'#preise');
        self::assertSame('moderate', $this->connection->fetchOne('SELECT price_level FROM venues WHERE id = ?', [$venue->id()]));
    }

    public function test_a_menu_price_overrides_a_level_set_by_hand(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = $this->venue(level: PriceLevel::Moderate);

        $this->save($venue, ['menuFrom' => '250', 'priceLevel' => 'moderate']);

        self::assertResponseRedirects($this->url($venue).'#preise');
        self::assertSame([25000, 'exclusive'], $this->connection->fetchNumeric('SELECT menu_from_rappen, price_level FROM venues WHERE id = ?', [$venue->id()]));
    }

    public function test_the_hint_on_the_computed_level_shows_only_with_a_menu_price(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = $this->venue(Package::Standard);
        $hint = 'Das Preisniveau wird aus «Menü ab pro Gast» berechnet.';

        self::assertStringNotContainsString($hint, $this->editor($venue)->filter('#preise')->text());

        $this->save($venue, ['menuFrom' => '120']);
        self::assertResponseRedirects($this->url($venue).'#preise');

        self::assertStringContainsString($hint, $this->editor($venue)->filter('#preise')->text());
    }

    public function test_room_rent_to_below_from_is_a_field_error(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = DetailVenues::minimal();

        $crawler = $this->save($venue, ['roomRentFrom' => '4000', 'roomRentTo' => '1500']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('true', $crawler->filter('#venue_prices_roomRentTo')->attr('aria-invalid'));
        self::assertNull($crawler->filter('#venue_prices_roomRentFrom')->attr('aria-invalid'));
        self::assertStringContainsString('«Saalmiete bis» braucht «Saalmiete ab» und ist nicht kleiner.', $crawler->filter('#preise')->text());
        self::assertSame([null, null], $this->connection->fetchNumeric('SELECT room_rent_from_rappen, room_rent_to_rappen FROM venues WHERE id = ?', [$venue->id()]));
        self::assertSame([], $this->purger()->venues);
    }

    public function test_room_rent_to_without_from_is_a_field_error(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = DetailVenues::minimal();

        $crawler = $this->save($venue, ['roomRentTo' => '1500']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('true', $crawler->filter('#venue_prices_roomRentTo')->attr('aria-invalid'));
        self::assertNull($this->connection->fetchOne('SELECT room_rent_to_rappen FROM venues WHERE id = ?', [$venue->id()]));
    }

    public function test_a_gratis_venue_shows_the_prices_notice_and_still_stores_them(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = $this->venue(Package::Free);

        $notice = $this->editor($venue)->filter('#preise .venue-card__hint');
        self::assertSame(['Im Paket Gratis sind die Preise im Profil nicht sichtbar. Gespeichert bleiben sie trotzdem.'], $notice->each(static fn (Crawler $hint): string => $hint->text()));

        $this->save($venue, ['menuFrom' => '90']);

        self::assertResponseRedirects($this->url($venue).'#preise');
        self::assertSame(9000, $this->connection->fetchOne('SELECT menu_from_rappen FROM venues WHERE id = ?', [$venue->id()]));
    }

    public function test_a_standard_venue_shows_no_prices_notice(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = $this->venue(Package::Standard);

        self::assertCount(0, $this->editor($venue)->filter('#preise .venue-card__hint'));
    }

    public function test_a_stale_save_is_a_409(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = DetailVenues::minimal();

        $form = $this->editor($venue)->filter('form[name="venue_prices"]')->form();
        $this->connection->executeStatement("UPDATE venues SET updated_at = updated_at + INTERVAL '1 hour' WHERE id = ?", [$venue->id()]);
        $crawler = $this->client->submit($form, ['venue_prices[menuFrom]' => '150']);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('150', $crawler->filter('#venue_prices_menuFrom')->attr('value'));
        self::assertCount(1, $crawler->filter('#preise .venue-card__stale'));
        self::assertNull($this->connection->fetchOne('SELECT menu_from_rappen FROM venues WHERE id = ?', [$venue->id()]));
    }

    private function venue(Package $package = Package::Free, ?PriceLevel $level = null): Venue
    {
        $venue = DetailVenues::minimal();
        $venue->changePackage($package, null);
        if (null !== $level) {
            $venue->changePriceLevel($level);
        }
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $em->flush();

        return $venue;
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
     * @param array<string, string> $values
     */
    private function save(Venue $venue, array $values): Crawler
    {
        $form = $this->editor($venue)->filter('form[name="venue_prices"]')->form();
        foreach ($values as $field => $value) {
            $form['venue_prices['.$field.']'] = $value;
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
