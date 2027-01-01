<?php

declare(strict_types=1);

namespace App\Tests\Application\Crm;

use App\Admin\ValueObject\AdminRole;
use App\Crm\Entity\Deal;
use App\Factory\ContactFactory;
use App\Factory\DealFactory;
use App\Factory\DealOfferFactory;
use App\Factory\VenueFactory;
use App\Tests\Support\Admin\AdminSession;
use App\Venues\ValueObject\Package;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Mime\Email;
use Zenstruck\Foundry\Test\Factories;

/**
 * «Angebot senden» on a deal's page (S38), as a Mitarbeiter. The handler's rules are in `SendDealOfferTest`.
 */
final class DealOfferTest extends WebTestCase
{
    use AdminSession;
    use ClockSensitiveTrait;
    use Factories;

    public function test_an_offer_goes_to_the_one_contact_with_a_working_link(): void
    {
        self::mockTime('2026-12-31 10:00:00 UTC');
        $this->logInAs(AdminRole::Editor, 'Nora Frei');
        $deal = $this->deal();
        $this->contact($deal, 'Laura');

        $page = $this->page($deal);
        self::assertSame('Angebot senden', $page->filter('#angebot .card__head button')->text());
        self::assertStringContainsString('Guten Tag Laura', $page->filter('#deal-offer-form textarea')->text(normalizeWhitespace: false));
        $this->client->submit($page->filter('#deal-offer-form')->form());

        self::assertResponseRedirects('/admin/crm/deals/'.$deal->id(), 303);
        $mail = $this->mail();
        self::assertSame('Unser Angebot für Schloss Seeblick', $mail->getSubject());
        $html = (string) $mail->getHtmlBody();
        foreach (['Guten Tag Laura', 'Schloss Seeblick', 'Premium', "CHF 1'200 zzgl. MwSt.", '12 Monate ab der Aktivierung.'] as $text) {
            self::assertStringContainsString($text, html_entity_decode($html, \ENT_QUOTES | \ENT_HTML5));
        }
        $path = '/angebot/'.$this->connection->fetchOne('SELECT token FROM crm_deal_offers WHERE deal_id = ?', [$deal->id()]);
        self::assertStringContainsString($path.'"', $html);

        $panel = $this->client->followRedirect();
        self::assertStringContainsString('Das Angebot ist gesendet.', $panel->filter('body')->text());
        $panel = $panel->filter('#angebot');
        foreach (['Laura Meier', 'laura@seeblick.example', 'Gesendet am 31.12.2026 von Nora Frei', 'Link gültig bis 29.06.2027', 'offen', 'Erneut senden'] as $text) {
            self::assertStringContainsString($text, $panel->text());
        }
        self::assertStringNotContainsString($path, $this->client->getCrawler()->filter('#angebot')->html(), 'The panel does not print the secret.');
        self::assertSame('offer', $this->connection->fetchOne('SELECT stage_code FROM crm_deals WHERE id = ?', [$deal->id()]));

        $this->client->request('GET', $path);
        self::assertResponseStatusCodeSame(200);
        self::assertSelectorTextContains('main', 'Schloss Seeblick');
    }

    public function test_with_several_contacts_the_greeting_names_the_chosen_one(): void
    {
        $this->logInAs(AdminRole::Editor);
        $deal = $this->deal();
        $this->contact($deal, 'Laura');
        $chosen = $this->contact($deal, 'Anna');

        $form = $this->page($deal)->filter('#deal-offer-form');
        self::assertStringContainsString('Guten Tag {contact.first_name}', $form->filter('textarea')->text(normalizeWhitespace: false));
        self::assertStringContainsString('{contact.first_name}, {offer.link}', $form->text());
        $crawler = $this->client->submit($form->form());
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('{contact.first_name}', $crawler->filter('#deal-offer-form textarea')->text(normalizeWhitespace: false));

        $this->client->submit($crawler->filter('#deal-offer-form')->form(['deal_offer[contact]' => $chosen]));

        self::assertResponseStatusCodeSame(303);
        self::assertSame('anna@seeblick.example', $this->connection->fetchOne('SELECT recipient_email FROM crm_deal_offers WHERE deal_id = ?', [$deal->id()]));
        self::assertStringContainsString('Guten Tag Anna', (string) $this->mail()->getHtmlBody());
    }

    public function test_a_second_offer_replaces_the_first(): void
    {
        $this->logInAs(AdminRole::Editor);
        $deal = $this->deal();
        $this->contact($deal, 'Laura');
        $first = DealOfferFactory::createOne(['deal' => $deal])->token();

        $this->client->submit($this->page($deal)->filter('#deal-offer-form')->form());
        $pills = $this->client->followRedirect()->filter('#angebot .pill')->each(static fn (Crawler $pill): string => $pill->text());

        self::assertSame(['offen', 'ersetzt'], $pills);
        $this->client->request('GET', '/angebot/'.$first);
        self::assertResponseStatusCodeSame(404);
        self::assertSelectorTextContains('h1', 'Dieser Link ist nicht mehr gültig');
    }

    public function test_the_panel_names_what_is_missing_and_a_post_is_refused(): void
    {
        $this->logInAs(AdminRole::Editor);
        $deal = DealFactory::createOne();

        $panel = $this->page($deal)->filter('#angebot');
        self::assertStringContainsString('Für ein Angebot fehlt noch: Paket, Wert, Kontakt mit E-Mail-Adresse.', $panel->text());
        self::assertCount(0, $panel->filter('button, dialog'));

        $this->assertRefused($deal, 'Für das Angebot fehlen Angaben.');
    }

    #[DataProvider('gaps')]
    public function test_one_gap_alone_is_named_and_a_post_is_refused(string $gap): void
    {
        $this->logInAs(AdminRole::Editor);
        $deal = DealFactory::new()->afterInstantiate(static function (Deal $deal) use ($gap): void {
            if ('Paket' !== $gap) {
                $deal->changePackage(Package::Premium);
            }
            if ('Wert' !== $gap) {
                $deal->changeAmount(120000);
            }
        })->create();
        ContactFactory::createOne(['company' => $deal->company(), 'email' => 'Kontakt mit E-Mail-Adresse' === $gap ? null : 'laura@seeblick.example']);

        $panel = $this->page($deal)->filter('#angebot');
        self::assertSame('Für ein Angebot fehlt noch: '.$gap.'.', $panel->filter('.crm-side__empty')->text());
        self::assertCount(0, $panel->filter('button, dialog'));

        $this->assertRefused($deal, 'Für das Angebot fehlen Angaben.');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function gaps(): iterable
    {
        yield 'no package' => ['Paket'];
        yield 'no price' => ['Wert'];
        yield 'a contact without an address' => ['Kontakt mit E-Mail-Adresse'];
    }

    public function test_a_mitarbeiter_sees_each_amount_but_no_sum(): void
    {
        $this->logInAs(AdminRole::Editor);
        $deal = $this->deal();
        $this->contact($deal, 'Laura');
        DealOfferFactory::new(['deal' => $deal, 'amountRappen' => 99000, 'sentAt' => new \DateTimeImmutable('-1 day')])->replaced()->create();
        DealOfferFactory::createOne(['deal' => $deal, 'amountRappen' => 120000]);

        $amounts = $this->page($deal)->filter('#angebot .deal-side__amount')->each(static fn (Crawler $amount): string => $amount->text());

        self::assertSame(["CHF 1'200", 'CHF 990'], $amounts);
        $html = html_entity_decode((string) $this->client->getResponse()->getContent(), \ENT_QUOTES | \ENT_HTML5);
        preg_match_all("/CHF\s[\d'’.]*\d/u", $html, $matches);
        self::assertEqualsCanonicalizing(["CHF 1'200", 'CHF 990'], array_values(array_unique($matches[0])), 'Every amount on the page is one offer\'s or the deal\'s own.');
        self::assertDoesNotMatchRegularExpression("/\b(2['’]?190|219000)\b/u", $html, 'The sum of the offers is nowhere, in the props of an island neither.');
    }

    public function test_a_confirmed_offer_shows_when_and_what_the_venue_answered(): void
    {
        $this->logInAs(AdminRole::Editor);
        $deal = $this->deal();
        // 00:05 in Zurich, still the day before in UTC.
        self::mockTime('2026-12-31 23:05:00 UTC');
        // Not in the order of the fields: the panel's is theirs.
        DealOfferFactory::new(['deal' => $deal])->confirmed(['remark' => "Bitte <b>per Post</b>.\nDanke!", 'invoice_company' => 'Seeblick AG'])->create();

        $panel = $this->page($deal)->filter('#angebot');

        self::assertSame(
            ['laura@seeblick.example', 'Bestätigt am 01.01.2027, 00:05', 'Firma: Seeblick AG', 'Bemerkung: Bitte <b>per Post</b>. Danke!'],
            array_values(array_filter(
                $panel->filter('.crm-side__detail')->each(static fn (Crawler $line): string => $line->text()),
                static fn (string $line): bool => !str_starts_with($line, 'Gesendet am'),
            )),
        );
        self::assertSame('bestätigt', $panel->filter('.pill')->text());
        self::assertSame(["CHF 1'200"], $panel->filter('.deal-side__amount')->each(static fn (Crawler $amount): string => $amount->text()));
    }

    public function test_a_lost_deal_has_no_button_and_a_post_is_refused(): void
    {
        $this->logInAs(AdminRole::Editor);
        $deal = $this->deal('lost');
        $this->contact($deal, 'Laura');

        $panel = $this->page($deal)->filter('#angebot');
        self::assertStringContainsString('Der Deal ist verloren.', $panel->text());
        self::assertCount(0, $panel->filter('button, dialog'));

        $this->assertRefused($deal, 'Der Deal ist verloren. Das Angebot wurde nicht gesendet.');
    }

    public function test_a_price_changed_meanwhile_brings_the_fresh_page(): void
    {
        $this->logInAs(AdminRole::Editor);
        $deal = $this->deal();
        $this->contact($deal, 'Laura');
        $form = $this->page($deal)->filter('#deal-offer-form')->form();
        $this->connection->executeStatement('UPDATE crm_deals SET amount_rappen = 99000 WHERE id = ?', [$deal->id()]);

        $this->client->submit($form);

        self::assertResponseRedirects('/admin/crm/deals/'.$deal->id(), 303);
        self::assertEmailCount(0);
        $page = $this->client->followRedirect();
        self::assertStringContainsString('Paket oder Wert haben sich inzwischen geändert.', $page->filter('body')->text());
        self::assertCount(0, $page->filter('dialog#deal-offer[data-dialog-open]'));
        self::assertStringContainsString('CHF 990', $page->filter('#deal-offer-form textarea')->text());
    }

    public function test_a_text_without_the_link_is_refused_at_the_field(): void
    {
        $this->logInAs(AdminRole::Editor);
        $deal = $this->deal();
        $this->contact($deal, 'Laura');

        $crawler = $this->client->submit($this->page($deal)->filter('#deal-offer-form')->form(['deal_offer[body]' => 'Mein eigener Text']));

        self::assertResponseStatusCodeSame(422);
        self::assertEmailCount(0);
        self::assertStringContainsString('Im Text fehlt der Platzhalter für den Link: {offer.link}.', $crawler->filter('#deal-offer-form')->text());
        self::assertSame('Mein eigener Text', $crawler->filter('#deal-offer-form textarea')->text());
    }

    public function test_a_refused_form_comes_back_open_on_the_deal_page(): void
    {
        $this->logInAs(AdminRole::Editor);
        $deal = $this->deal();
        $this->contact($deal, 'Laura');

        $crawler = $this->client->submit($this->page($deal)->filter('#deal-offer-form')->form(['deal_offer[subject]' => '', 'deal_offer[body]' => 'Mein eigener Text']));

        self::assertResponseStatusCodeSame(422);
        self::assertSame('/admin/crm/deals/'.$deal->id(), $crawler->filter('[data-crm-page]')->attr('data-crm-page'), 'A reload must not send the offer again.');
        self::assertCount(1, $crawler->filter('dialog[data-dialog-open]'), 'Only the offer, not the dialog «Gewonnen».');
        self::assertCount(1, $crawler->filter('dialog#deal-offer[data-dialog-open]'));
        self::assertCount(0, $crawler->filter('.toast'), 'The win form of the same page has not taken the post.');
        self::assertCount(1, $crawler->filter('#angebot'));
        self::assertStringContainsString('Bitte einen Wert eingeben.', $crawler->filter('#deal-offer-form')->text());
        self::assertSame('Mein eigener Text', $crawler->filter('#deal-offer-form textarea')->text());
        self::assertSame('Deals', $crawler->filter('.sidebar [aria-current]')->text());
        self::assertSame($deal->stage()->code(), $this->connection->fetchOne('SELECT stage_code FROM crm_deals WHERE id = ?', [$deal->id()]));
        self::assertEmailCount(0);
    }

    public function test_an_unknown_deal_is_not_found(): void
    {
        $this->logInAs(AdminRole::Editor);

        $this->client->request('POST', '/admin/crm/deals/019a0000-0000-7000-8000-000000000001/angebot');

        self::assertResponseStatusCodeSame(404);
    }

    private function assertRefused(Deal $deal, string $flash): void
    {
        $this->client->request('POST', '/admin/crm/deals/'.$deal->id().'/angebot', ['deal_offer' => ['subject' => 'Angebot', 'body' => '{offer.link}']]);

        self::assertResponseRedirects('/admin/crm/deals/'.$deal->id(), 303);
        self::assertEmailCount(0);
        self::assertStringContainsString($flash, $this->client->followRedirect()->filter('body')->text());
    }

    private function deal(?string $stage = null): Deal
    {
        $factory = DealFactory::new(['venue' => VenueFactory::new(['name' => 'Schloss Seeblick'])])->afterInstantiate(static function (Deal $deal): void {
            $deal->changePackage(Package::Premium);
            $deal->changeAmount(120000);
        });

        return (null === $stage ? $factory : $factory->inStage($stage))->create();
    }

    private function contact(Deal $deal, string $firstName): string
    {
        return ContactFactory::createOne([
            'company' => $deal->company(),
            'firstName' => $firstName,
            'lastName' => 'Meier',
            'email' => strtolower($firstName).'@seeblick.example',
        ])->id();
    }

    private function page(Deal $deal): Crawler
    {
        $page = $this->client->request('GET', '/admin/crm/deals/'.$deal->id());
        self::assertResponseIsSuccessful();

        return $page;
    }

    private function mail(): Email
    {
        $mail = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $mail);

        return $mail;
    }
}
