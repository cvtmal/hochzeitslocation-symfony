<?php

declare(strict_types=1);

namespace App\Tests\Application\Billing;

use App\Billing\Command\CancelInvoice;
use App\Billing\Command\SendInvoice;
use App\Billing\Exception\BillingRequestRefused;
use App\Billing\Exception\BillingUnavailable;
use App\Tests\Support\Billing\ShowsInvoiceScreens;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;

/**
 * «Senden» (S35): the prefilled mail, and what happens when it may be out or not.
 */
final class InvoiceSendScreenTest extends WebTestCase
{
    use Factories;
    use ShowsInvoiceScreens;

    public function test_the_mail_is_prefilled_and_sent(): void
    {
        $id = $this->issued();

        $form = $this->open(self::address($id, 'senden'))->filter('form[name="send_invoice"]')->form();
        self::assertSelectorNotExists('#invoice-already-sent');
        $values = $form->getValues();
        self::assertSame('rechnung@example.ch', $values['send_invoice[to]']);
        self::assertSame('Deine Rechnung RE-00001', $values['send_invoice[subject]']);
        self::assertStringContainsString('deine Rechnung RE-00001 über CHF 529.70. Sie ist zahlbar bis am 03.02.2027.', $values['send_invoice[text]']);

        $this->client->submit($form, ['send_invoice[to]' => 'chef@example.ch']);

        $this->assertLeadsTo(self::address($id), 'Die Rechnung ist an chef@example.ch gesendet.');
        self::assertSame('chef@example.ch', $this->column('sent_to', $id));
        self::assertSame(1, $this->billing->calls('send'));
    }

    public function test_an_earlier_mail_is_named(): void
    {
        $id = $this->issued();
        $this->dispatch(new SendInvoice($id, 'chef@example.ch', 'Rechnung', 'Hallo'));

        self::assertStringContainsString('an chef@example.ch.', $this->open(self::address($id, 'senden'))->filter('#invoice-already-sent')->text());
    }

    #[DataProvider('invalidValues')]
    public function test_invalid_input_is_refused(string $field, mixed $value, string $message): void
    {
        $id = $this->issued();
        $this->open(self::address($id, 'senden'));

        $this->client->request('POST', self::address($id, 'senden'), ['send_invoice' => [
            'to' => 'chef@example.ch', 'subject' => 'Rechnung', 'text' => 'Hallo', '_token' => 'csrf-token', $field => $value,
        ]]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#send_invoice_'.$field.'_error', $message);
        self::assertSame(0, $this->billing->calls('send'));
    }

    /**
     * @return iterable<string, array{string, mixed, string}>
     */
    public static function invalidValues(): iterable
    {
        $tooLong = str_repeat('a', 60).'@'.str_repeat(str_repeat('b', 60).'.', 4).'ch';

        yield 'no recipient' => ['to', '', 'Bitte eine gültige E-Mail-Adresse eingeben.'];
        yield 'no address' => ['to', 'chef', 'Bitte eine gültige E-Mail-Adresse eingeben.'];
        yield 'two addresses' => ['to', 'a@example.ch, b@example.ch', 'Bitte eine gültige E-Mail-Adresse eingeben.'];
        yield 'an address that is too long' => ['to', $tooLong, 'Bitte höchstens 254 Zeichen eingeben.'];
        yield 'an array' => ['to', ['chef@example.ch'], ''];
        yield 'invalid UTF-8' => ['subject', "\xff", 'ungültige Zeichen'];
        yield 'a long subject' => ['subject', str_repeat('ä', 151), 'Bitte höchstens 150 Zeichen eingeben.'];
        yield 'a subject of two lines' => ['subject', "Rechnung\nBcc: x", 'Der Betreff darf nur eine Zeile haben.'];
        yield 'no text' => ['text', '', 'Bitte einen Text eingeben.'];
        yield 'a long text' => ['text', str_repeat('a', 5001), 'Bitte höchstens 5000 Zeichen eingeben.'];
    }

    public function test_an_unknown_outcome_says_that_the_mail_may_be_out(): void
    {
        $id = $this->issued();
        $this->billing->failNext('send', BillingUnavailable::because('Timeout.'), afterwards: true);

        $this->open(self::address($id, 'senden'));
        $this->client->submitForm('Senden');

        $this->assertLeadsTo(self::address($id), 'Vielleicht ist die Mail schon draussen; schau in Bexio nach');
        self::assertNull($this->column('sent_at', $id));
    }

    public function test_a_refused_mail_keeps_the_typed_text(): void
    {
        $id = $this->issued();
        $this->billing->failNext('send', BillingRequestRefused::notFound());

        $this->open(self::address($id, 'senden'));
        $this->client->submitForm('Senden', ['send_invoice[text]' => 'Mein Text']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('.form-error', 'Bexio hat die Anfrage abgelehnt.');
        self::assertSelectorTextSame('#send_invoice_text', 'Mein Text');
    }

    public function test_only_an_issued_invoice_is_sent(): void
    {
        $draft = $this->draft();
        $this->client->request('GET', self::address($draft, 'senden'));
        $this->assertLeadsTo(self::address($draft), 'Das geht mit dem jetzigen Status der Rechnung nicht.');

        $cancelled = $this->issued();
        $form = $this->open(self::address($cancelled, 'senden'))->filter('form[name="send_invoice"]')->form();
        $this->dispatch(new CancelInvoice($cancelled));
        $this->client->submit($form);
        $this->assertLeadsTo(self::address($cancelled), 'Das geht mit dem jetzigen Status der Rechnung nicht.');
        self::assertSame(0, $this->billing->calls('send'));
    }
}
