<?php

declare(strict_types=1);

namespace App\Tests\Application\Portal;

use App\Cms\Form\VenueWeddingData;
use App\Factory\PortalVenueAccessFactory;
use App\Portal\ValueObject\LocationCard;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Portal\PortalSession;
use App\Tests\Support\Venues\DetailVenues;
use App\Venues\Entity\Venue;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;

final class LocationEditTest extends WebTestCase
{
    use Factories;
    use ImportsTownDataset;
    use PortalSession;

    /**
     * #86 (R-43, R-44, S20): one form around fifteen cards, «Grunddaten» first, the stated regions among them,
     * the note to our team last (#96).
     */
    public function test_a_manager_with_access_sees_fifteen_cards_in_one_form_and_no_staff_card(): void
    {
        $venue = $this->managedVenue();

        $crawler = $this->client->request('GET', $this->url($venue));

        self::assertResponseIsSuccessful();
        self::assertSame($venue->name(), $crawler->filter('.record-header h1')->text());
        $form = $crawler->filter('form#location-form');
        self::assertCount(1, $form);
        self::assertSame($this->url($venue), $form->attr('action'));
        self::assertCount(0, $crawler->filter('form form'));
        self::assertCount(15, $form->filter('div.venue-card'));
        self::assertSame(array_map(static fn (LocationCard $card): string => $card->anchor(), LocationCard::cases()), $form->filter('div.venue-card')->each(static fn (Crawler $card): string => (string) $card->attr('id')));
        self::assertSame('gaeste', $form->filter('div.venue-card')->first()->attr('id'));
        self::assertSame('hinweis', $form->filter('div.venue-card')->last()->attr('id'));
        self::assertSame('Grunddaten', $crawler->filter('#venue-card-capacity')->text());
        self::assertSame('Hinweis ans Team', $crawler->filter('#venue-card-team_note')->text());
        self::assertSame('Nur unser Team liest das. Es erscheint nicht auf deinem Profil.', $crawler->filter('#venue_team_note_teamNote_help')->text());
        self::assertStringContainsString($venue->name(), $crawler->filter('#gaeste .field__static')->text());
        self::assertCount(1, $crawler->filter('#regionen [name^="venue_regions[stated]"]')->first());
        self::assertCount(0, $crawler->filter('[name="venue_regions[primary]"], [name="venue_regions[primaryLocked]"]'));
        foreach (LocationCard::cases() as $card) {
            self::assertCount(1, $form->filter('#'.$card->anchor().' [name="'.$card->formName().'[loadedAt]"]'), $card->value);
        }
        self::assertSelectorNotExists('[name^="venue_basics["]');
        self::assertSelectorNotExists('[name^="venue_rating["]');
    }

    public function test_the_index_links_only_the_cards_a_manager_has(): void
    {
        $venue = $this->managedVenue();

        $crawler = $this->client->request('GET', $this->url($venue));

        self::assertResponseIsSuccessful();
        $index = $crawler->filter('details#bereiche');
        self::assertCount(15, $index->filter('h3'));
        self::assertSame('#rechnung', $index->filter('a:contains("Rechnungsadresse")')->attr('href'));
        self::assertSame($this->url($venue).'/fotos', $index->filterXPath('//a[normalize-space(.)="Fotos"]')->attr('href'));
        // Stammdaten, Google and the documents page are staff's: plain text here. See / Gegend has its card (#86).
        $plain = $index->filter('li')->reduce(static fn (Crawler $item): bool => 0 === $item->filter('a')->count())
            ->each(static fn (Crawler $item): string => $item->text());
        self::assertContains('Name', $plain);
        self::assertContains('Google Place ID', $plain);
        self::assertNotContains('See / Gegend', $plain);
        self::assertSame('#regionen', $index->filter('a:contains("See / Gegend")')->attr('href'));
        self::assertContains('PDFs (Menüs, Grundriss, Broschüre)', $plain);
        foreach ($index->filter('a')->each(static fn (Crawler $link): string => (string) $link->attr('href')) as $href) {
            if (str_starts_with($href, '#')) {
                self::assertCount(1, $crawler->filter($href), $href);
            }
        }
    }

    public function test_the_sidebar_keeps_my_locations_active_inside_a_location(): void
    {
        $crawler = $this->client->request('GET', $this->url($this->managedVenue()));

        self::assertSame('Meine Locations', $crawler->filter('.sidebar__item--active')->text());

        $crawler = $this->client->request('GET', '/konto/profil');

        self::assertSame('Profil', $crawler->filter('.sidebar__item--active')->text());
    }

    public function test_the_page_carries_the_portal_api_token(): void
    {
        $crawler = $this->client->request('GET', $this->url($this->managedVenue()));

        self::assertNotEmpty($crawler->filter('meta[name="csrf-token"]')->attr('content'));
    }

    public function test_the_town_lookup_answers_options(): void
    {
        $this->logInAsManager();

        $this->client->request('GET', '/konto/api/towns?q=meilen');

        self::assertResponseIsSuccessful();
        $answer = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertIsArray($answer);
        self::assertIsArray($answer['options']);
        self::assertSame(['value' => '8706 Meilen', 'label' => '8706 Meilen', 'detail' => 'Zürich'], $answer['options'][0]);
    }

    public function test_a_save_redirects_to_the_page_with_one_toast(): void
    {
        $venue = $this->managedVenue();

        $crawler = $this->client->request('GET', $this->url($venue));
        $this->client->submit($crawler->filter('form#location-form')->form(), ['venue_texts[texts][de][summary]' => 'Ein neuer Kurztext.']);

        self::assertResponseRedirects($this->url($venue));
        $crawler = $this->client->followRedirect();
        self::assertSame('Gespeichert: Texte.', $crawler->filter('.toast')->text());
    }

    public function test_haupt_art_and_lage_carry_one_line_of_help(): void
    {
        $crawler = $this->client->request('GET', $this->url($this->managedVenue()));

        self::assertResponseIsSuccessful();
        self::assertSame('venue_terms_mainKind_help', $crawler->filter('#venue_terms_mainKind')->attr('aria-describedby'));
        self::assertStringStartsWith('Steht auf deiner Karte in der Suche', $crawler->filter('span.field__help#venue_terms_mainKind_help')->text());
        self::assertSame('venue_terms_setting_help', $crawler->filter('#venue_terms_setting')->closest('fieldset')?->attr('aria-describedby'));
        self::assertStringStartsWith('Paare filtern die Suche nach Lage', $crawler->filter('span.field__help#venue_terms_setting_help')->text());
    }

    public function test_long_chip_groups_are_collapsed_and_name_how_many_are_ticked(): void
    {
        $crawler = $this->client->request('GET', $this->url($this->managedVenue()));

        self::assertResponseIsSuccessful();
        $collapsible = $crawler->filter('details.field--collapsible');
        self::assertSame(['venue_terms_kind', 'venue_terms_style', 'venue_wedding_amenity', 'venue_wedding_dining'], $collapsible->each(static fn (Crawler $group): string => (string) $group->filter('.choice-list')->attr('id')));
        self::assertSame([null, null, null, null], $collapsible->each(static fn (Crawler $group): ?string => $group->attr('open')));
        self::assertSame('nichts ausgewählt', $collapsible->filter('.field__summary-count')->first()->text());
        self::assertNotNull($crawler->filter('#venue_terms_setting')->closest('fieldset.field--group'));
    }

    public function test_the_essen_chips_carry_the_button_that_ticks_every_diet(): void
    {
        $crawler = $this->client->request('GET', $this->url($this->managedVenue()));

        self::assertResponseIsSuccessful();
        $field = $crawler->filter('#venue_wedding_dining')->closest('.field');
        self::assertNotNull($field);
        $button = $field->filter('button[type="button"][hidden][data-tick-values]');
        self::assertCount(1, $button);
        self::assertSame('Alles möglich', $button->text());
        self::assertSame(VenueWeddingData::DIET_CODES, explode(' ', (string) $button->attr('data-tick-values')));
        foreach (VenueWeddingData::DIET_CODES as $code) {
            self::assertCount(1, $field->filter('input[type="checkbox"][value="'.$code.'"]'), $code);
        }
    }

    private function managedVenue(): Venue
    {
        $venue = DetailVenues::minimal();
        PortalVenueAccessFactory::new()->active()->create(['user' => $this->logInAsManager(), 'venue' => $venue]);

        return $venue;
    }

    private function url(Venue $venue): string
    {
        return '/konto/locations/'.$venue->number();
    }
}
