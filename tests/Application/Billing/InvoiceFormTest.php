<?php

declare(strict_types=1);

namespace App\Tests\Application\Billing;

use App\Billing\Command\SaveInvoice;
use App\Billing\Exception\InvoiceNotFound;
use App\Billing\Exception\InvoiceNotInState;
use App\Billing\ValueObject\CustomerDetails;
use App\Billing\ValueObject\InvoiceLineInput;
use App\Billing\ValueObject\InvoiceStatus;
use App\Crm\Entity\Company;
use App\Crm\Entity\Deal;
use App\Crm\ValueObject\OfferConfirmationField;
use App\Factory\CompanyFactory;
use App\Factory\DealFactory;
use App\Factory\DealOfferFactory;
use App\Shared\Uid\EntityId;
use App\Tests\Application\Crm\FailsCommands;
use App\Tests\Application\Crm\ForgedPosts;
use App\Tests\Support\Admin\AdminSession;
use App\Venues\ValueObject\Package;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;

/**
 * Writing an invoice (S35): the picker, the prefilled form, and that no input gets past the form to a database error.
 */
final class InvoiceFormTest extends WebTestCase
{
    use AdminSession;
    use Factories;
    use FailsCommands;
    use ForgedPosts;

    private const string LIST = '/admin/rechnungen';
    private const string NEW = self::LIST.'/neu';

    public function test_without_a_location_the_page_asks_for_one_by_get(): void
    {
        $this->logInAs();

        $crawler = $this->client->request('GET', self::NEW);

        self::assertResponseIsSuccessful();
        self::assertSame('get', strtolower((string) $crawler->filter('form.form')->attr('method')));
        self::assertSame(self::NEW, $crawler->filter('form.form')->attr('action'));
        self::assertCount(1, $crawler->filter('input[name="company"]'));
        self::assertStringContainsString('\/admin\/api\/crm\/companies', $crawler->filter('form.form')->html());
        self::assertCount(0, $crawler->filter('[name^="invoice["]'));
    }

    public function test_the_picker_sent_empty_asks_again(): void
    {
        $this->logInAs();

        $crawler = $this->client->request('GET', self::NEW.'?company=');

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Bitte eine Location aus der Liste wählen.', $crawler->filter('form.form')->text());
    }

    public function test_an_unknown_location_deal_or_invoice_is_a_404(): void
    {
        $this->logInAs();
        $unknown = EntityId::generate();

        foreach (['?company='.$unknown, '?deal='.$unknown, '?company=Seeblick', '?deal=%ff', '?company[]='.$unknown, '?deal[a]=b'] as $query) {
            foreach (['GET', 'POST'] as $method) {
                $this->client->request($method, self::NEW.$query);
                self::assertResponseStatusCodeSame(404, $method.' '.$query);
            }
        }
        $this->client->request('GET', self::editUrl($unknown));
        self::assertResponseStatusCodeSame(404);
    }

    public function test_a_location_fills_in_the_customer_and_its_invoice_is_saved(): void
    {
        $this->logInAs();
        $company = self::company();

        $crawler = $this->client->request('GET', self::NEW.'?company='.$company->id());

        self::assertResponseIsSuccessful();
        self::assertSame(
            ['Seeblick Events AG', 'Seestrasse 1', '8000', 'Zürich', 'info@seeblick.example.ch', ''],
            array_map(
                static fn (string $field): string => (string) $crawler->filter('#invoice_'.$field)->attr('value'),
                ['customerName', 'customerStreet', 'customerPostcode', 'customerCity', 'customerEmail', 'title'],
            ),
        );
        self::assertCount(3, $crawler->filter('fieldset'));
        self::assertSame('1', $crawler->filter('#invoice_lines_0_quantity')->attr('value'));
        self::assertCount(0, $crawler->filter('[name="invoice[loadedAt]"]'));
        self::assertStringContainsString('Preise ohne MWST; 8.1 % kommen dazu.', $crawler->filter('main')->text());

        $this->submit(self::NEW.'?company='.$company->id(), [
            'customerEmail' => '',
            'title' => ' Werbung ',
            'issuedOn' => '2027-01-04',
            'dueOn' => '2027-01-04',
            'lines' => [
                0 => ['text' => "Banner\r\nJanuar", 'quantity' => '999', 'unitPrice' => "99'999.99"],
                2 => ['text' => 'Gratis', 'unitPrice' => '0'],
            ],
        ]);

        self::assertResponseStatusCodeSame(303);
        $row = $this->connection->fetchAssociative('SELECT * FROM billing_invoices');
        self::assertIsArray($row);
        self::assertResponseRedirects(self::LIST.'/'.$row['id']);
        self::assertSame(
            [$company->id(), null, 'Seeblick Events AG', null, 'Werbung', '2027-01-04', '2027-01-04', 'draft', 9_989_999_001],
            [$row['company_id'], $row['deal_id'], $row['customer_name'], $row['customer_email'], $row['title'], $row['issued_on'], $row['due_on'], $row['state'], (int) $row['net_rappen']],
        );
        self::assertSame(
            [[1, "Banner\nJanuar", 999, 9_999_999, 810], [2, 'Gratis', 1, 0, 810]],
            $this->lines((string) $row['id']),
        );
        self::assertSame(1, $this->auditRows());

        $this->client->request('GET', self::LIST);
        self::assertSelectorTextContains('.toast', 'Die Rechnung ist gespeichert.');
    }

    public function test_a_deal_fills_in_the_first_line_and_stays_with_the_invoice(): void
    {
        $this->logInAs();
        $deal = self::deal();

        $crawler = $this->client->request('GET', self::NEW.'?deal='.$deal->id());

        self::assertResponseIsSuccessful();
        self::assertSame('Paket Premium', $crawler->filter('#invoice_title')->attr('value'));
        self::assertSame("1'200", $crawler->filter('#invoice_lines_0_unitPrice')->attr('value'));
        self::assertCount(4, $crawler->filter('fieldset'));
        self::assertCount(0, $crawler->filter('#invoice-existing'));

        $this->submit(self::NEW.'?deal='.$deal->id());

        self::assertResponseStatusCodeSame(303);
        self::assertSame(
            [$deal->company()->id(), $deal->id(), 120_000],
            $this->connection->fetchNumeric('SELECT company_id, deal_id, net_rappen FROM billing_invoices'),
        );
    }

    public function test_a_confirmed_offer_fills_in_the_customer(): void
    {
        $this->logInAs();
        $deal = self::deal();
        DealOfferFactory::new()->confirmed([
            OfferConfirmationField::InvoiceCompany->value => 'Muster Events AG',
            OfferConfirmationField::InvoiceStreet->value => 'Rechnungsweg 5',
            OfferConfirmationField::InvoicePostcode->value => '3000',
            OfferConfirmationField::InvoiceTown->value => 'Bern',
        ])->create(['deal' => $deal]);

        $crawler = $this->client->request('GET', self::NEW.'?deal='.$deal->id());

        self::assertResponseIsSuccessful();
        self::assertSame(
            ['Muster Events AG', 'Rechnungsweg 5', '3000', 'Bern', 'info@seeblick.example.ch', 'Paket Premium', "1'200"],
            array_map(
                static fn (string $field): string => (string) $crawler->filter('#invoice_'.$field)->attr('value'),
                ['customerName', 'customerStreet', 'customerPostcode', 'customerCity', 'customerEmail', 'title', 'lines_0_unitPrice'],
            ),
        );
    }

    public function test_a_deal_with_an_amount_above_the_limit_of_a_line_is_refused_by_the_form(): void
    {
        $this->logInAs();
        $deal = self::deal(10_000_000);

        $crawler = $this->submit(self::NEW.'?deal='.$deal->id());

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString("Bitte einen Betrag von 0 bis 99'999.99 eingeben.", $crawler->filter('#invoice_lines_0_unitPrice_error')->text());
        self::assertSame("100'000", $crawler->filter('#invoice_lines_0_unitPrice')->attr('value'));
        self::assertSame(0, $this->invoices());
    }

    /**
     * @param array<string, mixed> $values
     */
    #[DataProvider('refusedValues')]
    public function test_a_refused_value_writes_nothing_and_keeps_what_was_typed(array $values, string $errorSelector, string $message): void
    {
        $this->logInAs();

        $crawler = $this->submit(self::NEW.'?deal='.self::deal()->id(), ['title' => 'Mein Titel', ...$values]);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString($message, $crawler->filter($errorSelector)->text());
        self::assertSame(0, $this->invoices());
        self::assertSame(0, $this->auditRows());
        if (!\array_key_exists('title', $values)) {
            self::assertSame('Mein Titel', $crawler->filter('#invoice_title')->attr('value'));
        }
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string, string}>
     */
    public static function refusedValues(): iterable
    {
        foreach (['customerName' => 200, 'customerStreet' => 150, 'customerPostcode' => 10, 'customerCity' => 100, 'title' => 80] as $field => $length) {
            yield $field.' empty' => [[$field => '  '], '#invoice_'.$field.'_error', 'Bitte einen Wert eingeben.'];
            yield $field.' too long' => [[$field => str_repeat('ä', $length + 1)], '#invoice_'.$field.'_error', 'höchstens '.$length.' Zeichen'];
            yield $field.' with a NUL' => [[$field => "a\0b"], '#invoice_'.$field.'_error', 'ungültige Zeichen'];
            yield $field.' not UTF-8' => [[$field => "a\xffb"], '#invoice_'.$field.'_error', 'ungültige Zeichen'];
            yield $field.' as a list' => [[$field => ['a']], '#invoice_'.$field.'_error', 'nicht gültig'];
        }

        yield 'e-mail without @' => [['customerEmail' => 'info'], '#invoice_customerEmail_error', 'gültige E-Mail-Adresse'];
        yield 'two e-mails' => [['customerEmail' => 'a@example.ch, b@example.ch'], '#invoice_customerEmail_error', 'gültige E-Mail-Adresse'];
        yield 'e-mail not UTF-8' => [['customerEmail' => "a\xff@example.ch"], '#invoice_customerEmail_error', 'ungültige Zeichen'];
        yield 'e-mail too long' => [['customerEmail' => 'a@'.str_repeat('example.', 32).'ch'], '#invoice_customerEmail_error', 'höchstens 254 Zeichen'];

        foreach (['issuedOn', 'dueOn'] as $field) {
            foreach (['empty' => '', 'no date' => 'morgen', '31 February' => '2027-02-31', 'year 202' => '0202-01-04', 'year 2019' => '2019-12-31', 'year 2207' => '2207-01-04', 'year 20270' => '20270-01-04', 'not UTF-8' => "2027-01-\xff", 'a list' => ['2027', '01', '04']] as $case => $day) {
                yield $field.' '.$case => [[$field => $day], '#invoice_'.$field.'_error', 'Bitte ein Datum zwischen 2020 und 2099 eingeben.'];
            }
        }
        yield 'due before its date' => [['issuedOn' => '2027-01-04', 'dueOn' => '2027-01-03'], '#invoice_dueOn_error', 'nicht vor ihrem Datum fällig'];

        foreach (['0', '-1', '1000', '1.5', '1,5', 'zwei', '99999999999999999999', "1\xff", ['1']] as $quantity) {
            yield 'quantity '.json_encode($quantity, \JSON_INVALID_UTF8_SUBSTITUTE) => [self::line(['quantity' => $quantity]), '#invoice_lines_0_quantity_error', 'Bitte eine ganze Zahl von 1 bis 999 eingeben.'];
        }
        foreach (["100'000", '-5', '1.234', 'gratis', '99999999999999999999', "5\xff", ['5']] as $price) {
            yield 'price '.json_encode($price, \JSON_INVALID_UTF8_SUBSTITUTE) => [self::line(['unitPrice' => $price]), '#invoice_lines_0_unitPrice_error', "Bitte einen Betrag von 0 bis 99'999.99 eingeben."];
        }
        yield 'text too long' => [self::line(['text' => str_repeat('ä', 1001)]), '#invoice_lines_0_text_error', 'höchstens 1000 Zeichen'];
        yield 'text with a NUL' => [self::line(['text' => "a\0b"]), '#invoice_lines_0_text_error', 'ungültige Zeichen'];
        yield 'text not UTF-8' => [self::line(['text' => "a\xffb"]), '#invoice_lines_0_text_error', 'ungültige Zeichen'];
        yield 'text as a list' => [self::line(['text' => ['a']]), '#invoice_lines_0_text_error', 'nicht gültig'];

        yield 'a row without a price' => [self::line(['unitPrice' => '']), '#invoice_lines_0_unitPrice_error', 'Bitte einen Betrag'];
        yield 'a row without a text' => [self::line(['text' => ' ']), '#invoice_lines_0_text_error', 'Bitte einen Text eingeben.'];
        yield 'a row without a quantity' => [self::line(['quantity' => '']), '#invoice_lines_0_quantity_error', 'Bitte eine ganze Zahl'];
        yield 'no line' => [self::line(['text' => '', 'unitPrice' => '']), '#invoice_lines_error', 'Bitte mindestens eine Position ausfüllen.'];
        yield 'lines that are no list' => [['lines' => 'x'], '#invoice_lines_error', 'ungültig'];
        yield 'a row that is no row' => [['lines' => [0 => 'x']], '#invoice_lines_0_error', 'nicht gültig'];
        yield 'a row with an unknown name' => [['lines' => ['x' => ['text' => 'a']]], '#invoice_lines_error', 'zusätzlichen Felder'];
        yield 'a row with a name that is not UTF-8' => [['lines' => ["\xff" => ['text' => 'a']]], '#invoice_lines_error', 'zusätzlichen Felder'];
        yield 'a row with an unknown field' => [self::line(['vatBasisPoints' => '0']), '#invoice_lines_0_error', 'zusätzlichen Felder'];
        yield '21 rows' => [['lines' => array_fill(0, 21, ['text' => 'Paket', 'quantity' => '1', 'unitPrice' => '1'])], '#invoice_lines_error', 'zusätzlichen Felder'];
        yield 'another company' => [['companyId' => EntityId::generate()], '.form-error', 'zusätzlichen Felder'];
    }

    public function test_a_form_that_is_no_list_is_refused(): void
    {
        $this->logInAs();

        $this->client->request('POST', self::NEW.'?deal='.self::deal()->id(), ['invoice' => 'x'], server: ['HTTP_SEC_FETCH_SITE' => 'same-origin']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->invoices());
    }

    /**
     * @param array<string, string> $fields
     * @param array<string, string> $server
     */
    #[DataProvider('forgedPosts')]
    public function test_a_forged_post_writes_nothing(array $fields, array $server): void
    {
        $this->logInAs();
        $url = self::NEW.'?deal='.self::deal()->id();
        $values = $this->client->request('GET', $url)->filter('form.content-editor')->form()->getPhpValues();
        unset($values['invoice']['_token']);

        $this->client->request('POST', $url, ['invoice' => [...$values['invoice'], ...$fields]], server: $server);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->invoices());
    }

    public function test_20_lines_are_saved(): void
    {
        $this->logInAs();

        $this->submit(self::NEW.'?deal='.self::deal()->id(), ['lines' => array_fill(0, 20, ['text' => 'Paket', 'quantity' => '999', 'unitPrice' => '99999.99'])]);

        self::assertResponseStatusCodeSame(303);
        self::assertSame(20, (int) $this->connection->fetchOne('SELECT count(*) FROM billing_invoice_lines'));
        self::assertSame(199_799_980_020, (int) $this->connection->fetchOne('SELECT net_rappen FROM billing_invoices'));
    }

    public function test_a_deal_with_an_invoice_says_so_and_still_gets_another(): void
    {
        $this->logInAs();
        $deal = self::deal();
        $url = self::NEW.'?deal='.$deal->id();
        $first = $this->draft($deal->id());

        $notice = $this->client->request('GET', $url)->filter('#invoice-existing');
        self::assertSame('Für diesen Deal gibt es schon eine Rechnung: Premium 2027 Entwurf', $notice->text(null, true));
        self::assertSame(self::LIST.'/'.$first, $notice->filter('a')->attr('href'));

        $crawler = $this->submit($url, ['title' => '']);
        self::assertResponseStatusCodeSame(422);
        self::assertCount(1, $crawler->filter('#invoice-existing'));

        $this->issue($first);
        $this->submit($url);
        self::assertResponseStatusCodeSame(303);
        self::assertSame(2, $this->invoices());

        $text = $this->client->request('GET', $url)->filter('#invoice-existing')->text(null, true);
        self::assertStringStartsWith('Für diesen Deal gibt es schon 2 Rechnungen:', $text);
        self::assertStringContainsString('RE-00001 Offen', $text);
    }

    public function test_a_cancelled_invoice_or_one_of_the_location_alone_is_no_notice(): void
    {
        $this->logInAs();
        $deal = self::deal();
        $this->issue($this->draft($deal->id()), 'cancelled');
        $this->draft(null, $deal->company()->id());

        $crawler = $this->client->request('GET', self::NEW.'?deal='.$deal->id());

        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter('#invoice-existing'));
    }

    public function test_a_draft_is_changed_and_an_emptied_row_falls_away(): void
    {
        $this->logInAs();
        $id = $this->draft(lines: [new InvoiceLineInput('Alt', 1, 100, 770), new InvoiceLineInput('Weg', 1, 200), new InvoiceLineInput('Bleibt', 2, 300)]);

        $crawler = $this->client->request('GET', self::editUrl($id));
        self::assertResponseIsSuccessful();
        self::assertCount(6, $crawler->filter('fieldset'));
        self::assertSame('Weg', $crawler->filter('#invoice_lines_1_text')->text());

        $this->submit(self::editUrl($id), ['customerCity' => 'Thun', 'lines' => [1 => ['text' => '', 'unitPrice' => ''], 4 => ['text' => 'Neu', 'unitPrice' => '4']]]);

        self::assertResponseRedirects(self::LIST.'/'.$id, 303);
        self::assertSame([[1, 'Alt', 1, 100, 770], [2, 'Bleibt', 2, 300, 810], [3, 'Neu', 1, 400, 810]], $this->lines($id));
        self::assertSame('Thun', $this->connection->fetchOne('SELECT customer_city FROM billing_invoices'));
        self::assertSame(2, $this->auditRows());
    }

    public function test_an_unchanged_save_dispatches_nothing(): void
    {
        $this->logInAs();
        $id = $this->draft(lines: [new InvoiceLineInput("Zeile 1\nZeile 2", 1, 49050)]);
        $this->connection->executeStatement("UPDATE billing_invoices SET updated_at = '2027-01-01 00:00:00+00'");

        $this->submit(self::editUrl($id));

        self::assertResponseRedirects(self::LIST.'/'.$id, 303);
        self::assertSame(1, $this->auditRows());
        self::assertSame(1798761600, (int) $this->connection->fetchOne('SELECT EXTRACT(EPOCH FROM updated_at)::bigint FROM billing_invoices'));
    }

    public function test_a_stale_form_is_a_409_and_keeps_what_was_typed(): void
    {
        $this->logInAs();
        $id = $this->draft(lines: array_fill(0, 5, new InvoiceLineInput('Paket', 1, 100)));

        // Somebody else shortens the invoice meanwhile: the row typed into is one the stored invoice no longer offers.
        $crawler = $this->submit(self::editUrl($id), ['title' => 'Getippt', 'lines' => [7 => ['text' => 'Achte', 'unitPrice' => '8']]], function () use ($id): void {
            $this->connection->executeStatement("UPDATE billing_invoices SET title = 'Inzwischen', updated_at = updated_at + interval '5 seconds'");
            $this->connection->executeStatement('DELETE FROM billing_invoice_lines WHERE invoice_id = ? AND position > 1', [$id]);
        });

        self::assertResponseStatusCodeSame(409);
        self::assertSelectorTextContains('.form-error', 'Jemand hat diese Rechnung inzwischen geändert.');
        self::assertSame(self::editUrl($id), $crawler->filter('.content-editor__stale a')->attr('href'));
        self::assertSame('Getippt', $crawler->filter('#invoice_title')->attr('value'));
        self::assertSame('Achte', $crawler->filter('#invoice_lines_7_text')->text());
        self::assertSame('Inzwischen', $this->connection->fetchOne('SELECT title FROM billing_invoices'));
    }

    public function test_a_malformed_token_of_the_stale_check_is_refused(): void
    {
        $this->logInAs();
        $id = $this->draft();

        foreach (['', 'x', '-1', '1.5', "1\xff", '1234567890123', ['1']] as $loadedAt) {
            $this->submit(self::editUrl($id), ['title' => 'Getippt', 'loadedAt' => $loadedAt]);

            self::assertResponseStatusCodeSame(422);
            self::assertSelectorTextContains('.form-error', 'Das Formular ist veraltet.');
        }
        self::assertSame('Premium 2027', $this->connection->fetchOne('SELECT title FROM billing_invoices'));
    }

    public function test_an_invoice_that_is_no_draft_cannot_be_edited(): void
    {
        $this->logInAs();
        $id = $this->draft();

        foreach (['transferring', 'open', 'paid', 'cancelled'] as $state) {
            'transferring' === $state
                ? $this->connection->executeStatement("UPDATE billing_invoices SET state = 'transferring'")
                : $this->issue($id, $state);

            foreach (['GET', 'POST'] as $method) {
                $this->client->request($method, self::editUrl($id));
                self::assertResponseRedirects(self::LIST.'/'.$id, 303, $method.' '.$state);
            }
            $this->client->request('GET', self::LIST);
            self::assertSelectorTextContains('.toast', 'Diese Rechnung ist kein Entwurf.');
        }
        self::assertSame(1, $this->auditRows());
    }

    public function test_an_invoice_issued_while_the_form_was_sent_is_not_overwritten(): void
    {
        $id = EntityId::generate();
        $this->insertDraft($id);
        $this->commandsFailWith(InvoiceNotInState::is(InvoiceStatus::Open));
        $this->logInAs();

        $this->submit(self::editUrl($id), ['title' => 'Getippt']);

        self::assertResponseRedirects(self::LIST.'/'.$id, 303);
        $this->client->request('GET', self::LIST);
        self::assertSelectorTextContains('.toast', 'Diese Rechnung ist kein Entwurf.');
    }

    public function test_an_invoice_deleted_while_the_form_was_sent_is_a_404(): void
    {
        $id = EntityId::generate();
        $this->insertDraft($id);
        $this->commandsFailWith(InvoiceNotFound::forId($id));
        $this->logInAs();

        $this->submit(self::editUrl($id), ['title' => 'Getippt']);

        self::assertResponseStatusCodeSame(404);
    }

    /**
     * Loads the form and posts it with the changes, as raw values, because a browser's form cannot hold all of them.
     *
     * @param array<string, mixed>    $changes   by field name, merged into what the form holds
     * @param (\Closure(): void)|null $meanwhile runs between the two requests
     */
    private function submit(string $url, array $changes = [], ?\Closure $meanwhile = null): Crawler
    {
        $values = $this->client->request('GET', $url)->filter('form.content-editor')->form()->getPhpValues();
        self::assertResponseIsSuccessful();
        if (null !== $meanwhile) {
            $meanwhile();
        }

        return $this->client->request('POST', $url, array_replace_recursive($values, ['invoice' => $changes]), server: ['HTTP_SEC_FETCH_SITE' => 'same-origin']);
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return array{lines: array{array<string, mixed>}}
     */
    private static function line(array $values): array
    {
        return ['lines' => [$values]];
    }

    private static function company(): Company
    {
        $company = CompanyFactory::createOne(['name' => 'Seeblick Events']);
        $company->changeLegalName('Seeblick Events AG');
        $company->changeAddress('Seestrasse 1, 8000 Zürich');
        $company->changeEmail('info@seeblick.example.ch');
        \Zenstruck\Foundry\Persistence\save($company);

        return $company;
    }

    private static function deal(int $amountRappen = 120_000): Deal
    {
        return DealFactory::createOne(['name' => 'Premium 2027', 'company' => self::company(), 'package' => Package::Premium, 'amountRappen' => $amountRappen]);
    }

    /**
     * @param list<InvoiceLineInput>|null $lines
     */
    private function draft(?string $dealId = null, ?string $companyId = null, ?array $lines = null): string
    {
        $id = EntityId::generate();
        $this->dispatch(new SaveInvoice(
            $id,
            $companyId ?? EntityId::generate(),
            $dealId,
            new CustomerDetails('Schloss Beispiel AG', 'Schlossweg 1', '3000', 'Bern', 'rechnung@example.ch'),
            'Premium 2027',
            new \DateTimeImmutable('2027-01-04'),
            new \DateTimeImmutable('2099-02-03'),
            $lines ?? [new InvoiceLineInput('Premium 2027', 1, 49000)],
        ));
        // The next request is another one: it must read the row, not what this one left in memory.
        $this->entityManager()->clear();

        return $id;
    }

    /**
     * Without the bus, which `commandsFailWith()` can only replace before its first use.
     */
    private function insertDraft(string $id): void
    {
        $this->connection->executeStatement(
            "INSERT INTO billing_invoices (id, company_id, customer_name, customer_street, customer_postcode, customer_city, title, issued_on, due_on, state, net_rappen, vat_rappen, total_rappen)
             VALUES (?, ?, 'Schloss Beispiel AG', 'Schlossweg 1', '3000', 'Bern', 'Premium 2027', '2027-01-04', '2027-02-03', 'draft', 100, 8, 110)",
            [$id, EntityId::generate()],
        );
        $this->connection->executeStatement(
            "INSERT INTO billing_invoice_lines (id, invoice_id, position, text, quantity, unit_price_rappen, vat_basis_points) VALUES (?, ?, 1, 'Paket', 1, 100, 810)",
            [EntityId::generate(), $id],
        );
    }

    private function issue(string $id, string $state = 'open'): void
    {
        $this->connection->executeStatement("UPDATE billing_invoices SET state = ?, reference = '1', number = 'RE-00001' WHERE id = ?", [$state, $id]);
        $this->entityManager()->clear();
    }

    private static function editUrl(string $id): string
    {
        return self::LIST.'/'.$id.'/bearbeiten';
    }

    /**
     * @return list<list<mixed>>
     */
    private function lines(string $id): array
    {
        return $this->connection->fetchAllNumeric('SELECT position, text, quantity, unit_price_rappen, vat_basis_points FROM billing_invoice_lines WHERE invoice_id = ? ORDER BY position', [$id]);
    }

    private function invoices(): int
    {
        return (int) $this->connection->fetchOne('SELECT count(*) FROM billing_invoices');
    }

    private function auditRows(): int
    {
        return (int) $this->connection->fetchOne("SELECT count(*) FROM admin_audit_log WHERE subject_type = 'invoice'");
    }
}
