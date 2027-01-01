<?php

declare(strict_types=1);

namespace App\Tests\Unit\Billing;

use App\Billing\BillingFailure;
use App\Billing\Command\RefreshInvoices;
use App\Billing\Exception\BillingNotConfigured;
use App\Billing\Exception\BillingRequestRefused;
use App\Billing\Exception\BillingUnavailable;
use App\Billing\Exception\CustomerNotChosen;
use App\Billing\Exception\InvalidInvoiceLines;
use App\Billing\Exception\InvoiceHasPayments;
use App\Billing\Exception\InvoiceNotFound;
use App\Billing\Exception\InvoiceNotInState;
use App\Billing\Exception\InvoiceTotalDiffers;
use App\Billing\Exception\StaleInvoice;
use App\Billing\ValueObject\InvoiceStatus;
use App\Billing\ValueObject\InvoiceTab;
use App\Shared\Exception\DomainException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Translation\Loader\YamlFileLoader;
use Symfony\Component\Translation\Translator;

final class BillingFailureTest extends TestCase
{
    private const string CATALOGUE = __DIR__.'/../../../translations/billing+intl-icu.de.yaml';

    /**
     * @param non-empty-string $start
     */
    #[DataProvider('failures')]
    public function test_every_failure_has_its_sentence(DomainException $failure, string $start): void
    {
        $message = BillingFailure::message($failure);

        self::assertNotNull($message);
        self::assertStringStartsWith($start, $message->trans(self::translator()));
        self::assertEquals($message, BillingFailure::message(new HandlerFailedException(new Envelope(new RefreshInvoices()), [$failure])));
    }

    /**
     * @return iterable<string, array{DomainException, non-empty-string}>
     */
    public static function failures(): iterable
    {
        yield 'not set up' => [BillingNotConfigured::missing('token'), 'Die Rechnungsstellung ist noch nicht eingerichtet.'];
        yield 'token refused' => [BillingNotConfigured::tokenRefused(), 'Bexio nimmt den Token nicht an.'];
        yield 'right missing' => [BillingNotConfigured::rightMissing(), 'Dem Token fehlt ein Recht.'];
        yield 'refused' => [BillingRequestRefused::because('title is too long'), 'Bexio hat die Anfrage abgelehnt: title is too long'];
        yield 'not there' => [BillingRequestRefused::notFound(), 'Bexio hat die Anfrage abgelehnt. Vielleicht'];
        yield 'unavailable' => [BillingUnavailable::because('HTTP 503'), 'Bexio antwortet gerade nicht.'];
        yield 'no customer' => [CustomerNotChosen::create(), 'Wähle zuerst den Kunden'];
        yield 'lines' => [InvalidInvoiceLines::count(21), 'Eine Rechnung hat mindestens eine und höchstens 20 Positionen.'];
        yield 'payments' => [InvoiceHasPayments::create(), 'In Bexio ist schon eine Zahlung'];
        yield 'not found' => [InvoiceNotFound::forId('x'), 'Diese Rechnung gibt es nicht mehr.'];
        yield 'state' => [InvoiceNotInState::is(InvoiceStatus::Paid), 'Das geht mit dem jetzigen Status'];
        yield 'total' => [InvoiceTotalDiffers::between(52970, 50000), 'Bexio kommt auf ein anderes Total.'];
        yield 'stale' => [StaleInvoice::create(), 'Jemand hat diese Rechnung inzwischen geändert.'];
    }

    public function test_no_exception_of_the_module_is_forgotten(): void
    {
        $files = glob(__DIR__.'/../../../src/Billing/Exception/*.php');
        self::assertIsArray($files);
        $covered = array_map(static fn (array $case): string => new \ReflectionClass($case[0])->getShortName(), iterator_to_array(self::failures()));

        self::assertEqualsCanonicalizing(array_map(static fn (string $file): string => basename($file, '.php'), $files), array_values(array_unique($covered)));
    }

    public function test_only_a_draft_is_said_to_stay_one(): void
    {
        $failure = BillingNotConfigured::missing('token');

        self::assertStringEndsWith('Bexio ein. Die Rechnung bleibt ein Entwurf.', (string) BillingFailure::message($failure, staysDraft: true)?->trans(self::translator()));
        self::assertStringEndsWith('Bexio ein.', (string) BillingFailure::message($failure)?->trans(self::translator()));
    }

    public function test_a_foreign_failure_has_none(): void
    {
        $failure = new \RuntimeException('SQLSTATE');

        self::assertNull(BillingFailure::message($failure));
        self::assertNull(BillingFailure::message(new HandlerFailedException(new Envelope(new RefreshInvoices()), [$failure])));
    }

    public function test_every_tab_has_a_label_and_every_state_a_tab(): void
    {
        $states = [];
        foreach (InvoiceTab::cases() as $tab) {
            self::assertTrue(self::translator()->getCatalogue('de')->has('invoice.list.tab.'.$tab->value, 'billing'));
            if (InvoiceTab::All !== $tab) {
                $states = [...$states, ...$tab->statuses()];
            }
        }

        self::assertSame(InvoiceStatus::cases(), $states);
    }

    private static function translator(): Translator
    {
        $translator = new Translator('de');
        $translator->addLoader('yaml', new YamlFileLoader());
        $translator->addResource('yaml', self::CATALOGUE, 'de', 'billing+intl-icu');

        return $translator;
    }
}
