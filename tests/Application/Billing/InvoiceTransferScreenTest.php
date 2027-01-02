<?php

declare(strict_types=1);

namespace App\Tests\Application\Billing;

use App\Billing\Command\PrepareCustomer;
use App\Billing\Exception\BillingNotConfigured;
use App\Billing\Exception\BillingRequestRefused;
use App\Billing\Exception\BillingUnavailable;
use App\Billing\ValueObject\CustomerDetails;
use App\Shared\Exception\DomainException;
use App\Tests\Support\Billing\ShowsInvoiceScreens;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;

/**
 * «Übertragen» (S35): choosing the customer, and where each failure leads.
 */
final class InvoiceTransferScreenTest extends WebTestCase
{
    use Factories;
    use ShowsInvoiceScreens;

    private const string SUBMIT = '#transfer-form button[type="submit"]';

    public function test_without_a_hit_a_new_customer_is_preselected_and_gets_the_invoice(): void
    {
        $id = $this->draft();

        $crawler = $this->open(self::address($id, 'uebertragen'));
        self::assertSame(['neu'], self::choices($crawler));
        self::assertSame('neu', $crawler->filter('input[type="radio"][checked]')->attr('value'));
        self::assertSame('Schloss Beispiel AG', $crawler->filter('#transfer-q')->attr('value'));
        self::assertStringContainsString('CHF 529.70', $crawler->filter('.billing-totals')->text());

        $this->client->submit($crawler->filter('#transfer-form')->form());

        $this->assertLeadsTo(self::address($id), 'Jetzt kannst du sie senden.');
        $this->assertState('open', $id);
        self::assertSame('1', $this->linked());
    }

    public function test_hits_by_address_and_by_name_are_listed_once_and_none_is_preselected(): void
    {
        $this->elsewhere->createCustomer(new CustomerDetails('Schloss Beispiel AG', 'Altweg 9', '3001', 'Bern', 'rechnung@example.ch'));
        $this->elsewhere->createCustomer(new CustomerDetails('Anna Muster', '', '', '', 'rechnung@example.ch'));
        $this->elsewhere->createCustomer(new CustomerDetails('Schloss Beispiel AG, Filiale', 'Seeweg 2', '3600', 'Thun', null));
        $id = $this->draft();

        $crawler = $this->open(self::address($id, 'uebertragen'));

        self::assertSame(['1', '2', '3', 'neu'], self::choices($crawler));
        self::assertSame([
            'Schloss Beispiel AG · Altweg 9, 3001 Bern · rechnung@example.ch',
            'Anna Muster · rechnung@example.ch',
            'Schloss Beispiel AG, Filiale · Seeweg 2, 3600 Thun',
            'Neuen Kunden anlegen',
        ], $crawler->filter('#transfer-form .choice')->each(static fn (Crawler $choice): string => trim($choice->text())));
        self::assertCount(0, $crawler->filter('input[type="radio"][checked]'));

        $this->client->submit($crawler->filter('#transfer-form')->form());
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#transfer_customer_error', 'Bitte wähle den Kunden');

        $this->client->submit($this->client->getCrawler()->filter('#transfer-form')->form(['transfer[customer]' => '2']));
        $this->assertLeadsTo(self::address($id), 'Die Rechnung ist ausgestellt.');
        self::assertSame('2', $this->linked());
        self::assertSame(0, $this->billing->calls('createCustomer'));
    }

    public function test_a_customer_found_with_another_term_can_be_chosen(): void
    {
        $this->elsewhere->createCustomer(new CustomerDetails('Anna Muster', 'Dorfweg 1', '3000', 'Bern', null));
        $id = $this->draft();

        $search = $this->open(self::address($id, 'uebertragen'))->filter('#main form[role="search"]')->form(['q' => ' muster ']);
        $crawler = $this->client->submit($search);
        self::assertSame(['1', 'neu'], self::choices($crawler));

        $this->client->submit($crawler->filter('#transfer-form')->form(['transfer[customer]' => '1']));

        $this->assertLeadsTo(self::address($id), 'Die Rechnung ist ausgestellt.');
        self::assertSame('1', $this->linked());
    }

    /**
     * @param array<string, mixed> $query
     */
    #[DataProvider('oddQueries')]
    public function test_an_odd_query_searches_for_the_name(array $query): void
    {
        $this->client->request('GET', self::address($this->draft(), 'uebertragen'), $query);

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('#transfer-q[value="Schloss Beispiel AG"]');
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function oddQueries(): iterable
    {
        yield 'arrays' => [['q' => ['a'], 'kunde' => ['neu']]];
        yield 'an empty term' => [['q' => '  ']];
        yield 'invalid UTF-8' => [['q' => "\xff"]];
        yield 'a NUL' => [['q' => "a\0b"]];
    }

    /**
     * @param array<string, mixed> $values
     */
    #[DataProvider('tamperedValues')]
    public function test_a_tampered_choice_is_refused(array $values): void
    {
        $id = $this->draft();
        $this->open(self::address($id, 'uebertragen'));

        $this->client->request('POST', self::address($id, 'uebertragen'), ['transfer' => $values + ['_token' => 'csrf-token']]);

        self::assertResponseStatusCodeSame(422);
        $this->assertState('draft', $id);
        self::assertSame(0, $this->billing->calls('createCustomer'));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function tamperedValues(): iterable
    {
        yield 'a customer that was not found' => [['customer' => '99']];
        yield 'an array' => [['customer' => ['1']]];
        yield 'an array as the linked customer' => [['customer' => 'neu', 'linked' => ['1']]];
        yield 'nothing' => [[]];
    }

    #[DataProvider('searchFailures')]
    public function test_a_failed_search_is_a_message_without_a_submit_button(DomainException $failure, string $message): void
    {
        $id = $this->draft();
        $crawler = $this->open(self::address($id, 'uebertragen'));
        $form = $crawler->filter('#transfer-form')->form();

        $this->billing->failNext('searchCustomers', $failure);
        $crawler = $this->open(self::address($id, 'uebertragen'));
        self::assertStringContainsString($message, $crawler->filter('.form-error')->text());
        self::assertCount(0, $crawler->filter(self::SUBMIT));

        // The same on the POST, and nothing was sent.
        $this->billing->failNext('searchCustomers', $failure);
        $this->client->submit($form);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.form-error', $message);
        $this->assertState('draft', $id);
        self::assertSame(0, $this->billing->calls('createCustomer'));
    }

    /**
     * @return iterable<string, array{DomainException, string}>
     */
    public static function searchFailures(): iterable
    {
        yield 'not set up' => [BillingNotConfigured::missing('api_token'), 'Die Rechnung bleibt ein Entwurf.'];
        yield 'unavailable' => [BillingUnavailable::because('Timeout.'), 'Bexio antwortet gerade nicht.'];
        yield 'refused' => [BillingRequestRefused::notFound(), 'Bexio hat die Anfrage abgelehnt.'];
    }

    public function test_a_linked_customer_stays_without_a_search(): void
    {
        $id = $this->linkedDraft();

        $crawler = $this->open(self::address($id, 'uebertragen'));
        self::assertStringContainsString('Kunde ist verknüpft', $crawler->filter('#main')->text());
        self::assertSame([], self::choices($crawler));
        self::assertSame(0, $this->billing->calls('searchCustomers'));

        $this->client->submit($crawler->filter('#transfer-form')->form());
        $this->assertLeadsTo(self::address($id), 'Die Rechnung ist ausgestellt.');
        self::assertSame('1', $this->linked());
    }

    public function test_another_customer_replaces_the_linked_one(): void
    {
        $id = $this->linkedDraft();
        $this->elsewhere->createCustomer(new CustomerDetails('Schloss Beispiel AG', 'Seeweg 2', '3600', 'Thun', null));

        $this->open(self::address($id, 'uebertragen'));
        $crawler = $this->client->clickLink('Anderen Kunden wählen');
        self::assertSame(['1', '2', 'neu'], self::choices($crawler));
        self::assertSame('neu', $crawler->filter('form[role="search"] input[name="kunde"]')->attr('value'));

        $this->client->submit($crawler->filter('#transfer-form')->form(['transfer[customer]' => '2']));
        $this->assertLeadsTo(self::address($id), 'Die Rechnung ist ausgestellt.');
        self::assertSame('2', $this->linked());
    }

    public function test_a_customer_linked_since_the_page_was_opened_wins_over_the_choice(): void
    {
        $id = $this->draft();
        $form = $this->open(self::address($id, 'uebertragen'))->filter('#transfer-form')->form();
        $this->dispatch(new PrepareCustomer($id, null, true, null));

        $this->client->submit($form);

        $this->assertLeadsTo(self::address($id), 'Die Rechnung ist ausgestellt.');
        self::assertSame('1', $this->linked());
        self::assertSame(1, $this->billing->calls('createCustomer'));
    }

    public function test_a_new_customer_with_an_unknown_outcome_leads_back_to_the_search(): void
    {
        $id = $this->draft(email: null);
        $search = $this->open(self::address($id, 'uebertragen'))->filter('#main form[role="search"]')->form(['q' => 'Muster']);
        $crawler = $this->client->submit($search);
        $this->billing->failNext('createCustomer', BillingUnavailable::because('Timeout.'), afterwards: true);

        $this->client->submit($crawler->filter('#transfer-form')->form());

        $crawler = $this->assertLeadsTo(self::address($id, 'uebertragen'), 'Vielleicht ist der neue Kunde schon angelegt.');
        self::assertSame(['1', 'neu'], self::choices($crawler));
        self::assertCount(0, $crawler->filter('input[type="radio"][checked]'));
        $this->assertState('draft', $id);
    }

    public function test_a_refused_new_customer_leaves_a_draft(): void
    {
        $id = $this->draft();
        $this->billing->failNext('createCustomer', BillingRequestRefused::notFound());

        $this->submitTransfer($id);

        $this->assertLeadsTo(self::address($id), 'wähle beim Übertragen einen anderen Kunden. Bexio hat die Anfrage abgelehnt.');
        $this->assertState('draft', $id);
    }

    #[DataProvider('refusals')]
    public function test_a_refused_invoice_is_a_draft_again(DomainException $failure, string $message): void
    {
        $id = $this->draft();
        $this->billing->failNext('createDraft', $failure);

        $this->submitTransfer($id);

        $this->assertLeadsTo(self::address($id), $message);
        $this->assertState('draft', $id);
    }

    /**
     * @return iterable<string, array{DomainException, string}>
     */
    public static function refusals(): iterable
    {
        yield 'refused' => [BillingRequestRefused::notFound(), 'Die Rechnung ist wieder ein Entwurf. Prüfe ihre Angaben und übertrage sie noch einmal, wenn nötig an einen anderen Kunden. Bexio hat'];
        yield 'not set up' => [BillingNotConfigured::missing('tax_id'), 'Einstellungen → Bexio ein. Die Rechnung bleibt ein Entwurf.'];
    }

    public function test_an_unknown_outcome_is_repeated_with_the_linked_customer(): void
    {
        $id = $this->draft();
        $this->billing->failNext('issue', BillingUnavailable::because('Timeout.'), afterwards: true);

        $this->submitTransfer($id);

        $crawler = $this->assertLeadsTo(self::address($id), 'Bexio antwortet gerade nicht.');
        self::assertSelectorTextContains('#invoice-unknown-outcome', 'es entsteht keine zweite Rechnung');
        $this->assertState('transferring', $id);

        $this->client->click($crawler->selectLink('Erneut übertragen')->link());
        self::assertSelectorNotExists('a[href*="kunde=neu"]');
        $crawler = $this->open(self::address($id, 'uebertragen').'?kunde=neu');
        self::assertSame([], self::choices($crawler));

        $this->client->submit($crawler->filter('#transfer-form')->form());
        $this->assertLeadsTo(self::address($id), 'Die Rechnung ist ausgestellt.');
        $this->assertState('open', $id);
        self::assertCount(1, $this->elsewhere->invoices(['1', '2', '3']));
    }

    public function test_an_issued_invoice_is_not_transferred_again(): void
    {
        $id = $this->issued();

        $this->client->request('GET', self::address($id, 'uebertragen'));

        $this->assertLeadsTo(self::address($id), 'Das geht mit dem jetzigen Status der Rechnung nicht.');
    }

    private function submitTransfer(string $id): void
    {
        $this->client->submit($this->open(self::address($id, 'uebertragen'))->filter('#transfer-form')->form());
    }

    private function linkedDraft(): string
    {
        $id = $this->draft();
        $this->dispatch(new PrepareCustomer($id, null, true, null));

        return $id;
    }

    private function linked(): mixed
    {
        return $this->connection->fetchOne('SELECT reference FROM billing_customers WHERE company_id = ?', [self::COMPANY]);
    }

    /**
     * @return list<string|null>
     */
    private static function choices(Crawler $crawler): array
    {
        return $crawler->filter('#transfer-form input[type="radio"]')->each(static fn (Crawler $radio): ?string => $radio->attr('value'));
    }
}
