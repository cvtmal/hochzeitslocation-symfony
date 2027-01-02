<?php

declare(strict_types=1);

namespace App\Tests\Integration\Crm;

use App\Billing\Extension\CustomerDirectory;
use App\Billing\ValueObject\InvoiceLineInput;
use App\Billing\ValueObject\InvoicePrefill;
use App\Crm\Entity\Company;
use App\Crm\Entity\Deal;
use App\Crm\Extension\InvoiceCustomerDirectory;
use App\Crm\ReadModel\InvoicePrefillQuery;
use App\Crm\ValueObject\OfferConfirmationField;
use App\Crm\ValueObject\TaskKind;
use App\Factory\BillingInvoiceFactory;
use App\Factory\CompanyFactory;
use App\Factory\ContactFactory;
use App\Factory\DealFactory;
use App\Factory\DealOfferFactory;
use App\Factory\RenewalFactory;
use App\Factory\TaskFactory;
use App\Factory\VenueFactory;
use App\Geo\Entity\Town;
use App\Shared\Twig\SwissFormatExtension;
use App\Shared\Uid\EntityId;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\Package;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Contracts\Translation\TranslatorInterface;
use Zenstruck\Foundry\Test\Factories;

use function Zenstruck\Foundry\Persistence\repository;

/**
 * What a new invoice starts with (S35): every detail comes from the first source that has it.
 */
final class InvoiceCustomerDirectoryTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ImportsTownDataset;
    use RollsBackDatabase;

    public function test_a_location_gives_its_own_details(): void
    {
        $company = $this->company('Seeblick Events', legalName: 'Seeblick Events AG', address: 'Seestrasse 1, 8000 Zürich', email: 'info@seeblick.example.ch');
        ContactFactory::createOne(['company' => $company, 'email' => 'laura@seeblick.example.ch']);

        self::assertEquals(
            new InvoicePrefill($company->id(), null, 'Seeblick Events AG', 'Seestrasse 1', '8000', 'Zürich', 'info@seeblick.example.ch', '', null, null),
            $this->directory()->forCompany($company->id()),
        );
    }

    public function test_a_location_with_nothing_but_its_name_leaves_the_rest_empty(): void
    {
        $company = $this->company('Seeblick Events');

        self::assertEquals(
            new InvoicePrefill($company->id(), null, 'Seeblick Events', '', '', '', null, '', null, null),
            $this->directory()->forCompany($company->id()),
        );
    }

    public function test_the_name_falls_back_to_the_eintrag_and_then_to_the_location(): void
    {
        $venue = $this->venue(legalName: 'Schloss Seeblick AG');

        self::assertSame('Seeblick Events GmbH', $this->ofCompany($this->company('Seeblick', $venue, legalName: 'Seeblick Events GmbH'))->name);
        self::assertSame('Schloss Seeblick AG', $this->ofCompany($this->company('Seeblick', $this->venue(legalName: 'Schloss Seeblick AG')))->name);
        self::assertSame('Seeblick', $this->ofCompany($this->company('Seeblick', $this->venue()))->name);
    }

    public function test_the_billing_address_of_the_eintrag_comes_first(): void
    {
        $venue = $this->venue(billingAddress: "Schloss Seeblick AG\nPostfach\n3000 Bern 7", street: 'Schlossweg 3', town: true);

        self::assertSame(['Postfach', '3000', 'Bern 7'], $this->addressOf($this->company('Seeblick', $venue, address: 'Seestrasse 1, 8000 Zürich')));
    }

    public function test_an_unreadable_billing_address_gives_way_to_the_address_of_the_location(): void
    {
        $venue = $this->venue(billingAddress: 'siehe Vertrag', street: 'Schlossweg 3', town: true);

        self::assertSame(['Seestrasse 1', '8000', 'Zürich'], $this->addressOf($this->company('Seeblick', $venue, address: 'Seestrasse 1, 8000 Zürich')));
    }

    public function test_the_address_of_the_eintrag_comes_last(): void
    {
        $venue = $this->venue(billingAddress: 'siehe Vertrag', street: 'Schlossweg 3', town: true);

        self::assertSame(['Schlossweg 3', $venue->zip(), $venue->town()?->name()], $this->addressOf($this->company('Seeblick', $venue, address: 'am See')));
    }

    public function test_an_address_nobody_can_read_goes_into_the_street_on_one_line(): void
    {
        $company = $this->company('Seeblick', $this->venue(billingAddress: "Schloss Seeblick AG\n".str_repeat('lang ', 60)), address: 'am See');

        [$street, $postcode, $city] = $this->addressOf($company);

        self::assertStringStartsWith('Schloss Seeblick AG, lang lang', $street);
        self::assertSame(150, mb_strlen($street));
        self::assertSame(['', ''], [$postcode, $city]);
    }

    public function test_an_eintrag_without_a_street_still_gives_its_town(): void
    {
        $venue = $this->venue(town: true);

        self::assertSame(['', $venue->zip(), $venue->town()?->name()], $this->addressOf($this->company('Seeblick', $venue)));
    }

    public function test_the_email_falls_back_to_the_first_contact_that_has_one(): void
    {
        $company = $this->company('Seeblick');
        ContactFactory::createOne(['company' => $company, 'firstName' => 'Anna', 'lastName' => 'Amsler', 'email' => null]);
        ContactFactory::createOne(['company' => $company, 'firstName' => 'Zoe', 'lastName' => 'Meier', 'email' => 'zoe@seeblick.example.ch']);
        ContactFactory::createOne(['company' => $company, 'firstName' => 'Laura', 'lastName' => 'Meier', 'email' => 'laura@seeblick.example.ch']);

        self::assertSame('laura@seeblick.example.ch', $this->ofCompany($company)->email);
    }

    public function test_a_deal_gives_its_package_period_and_amount(): void
    {
        $company = $this->company('Seeblick Events', legalName: 'Seeblick Events AG', address: 'Seestrasse 1, 8000 Zürich', email: 'info@seeblick.example.ch');
        $deal = DealFactory::createOne([
            'name' => 'Premium 2027',
            'company' => $company,
            'package' => Package::Premium,
            'amountRappen' => 120_000,
            'contractStartOn' => new \DateTimeImmutable('2027-01-01'),
            'contractEndOn' => new \DateTimeImmutable('2027-12-31'),
        ]);

        self::assertEquals(
            new InvoicePrefill($company->id(), $deal->id(), 'Seeblick Events AG', 'Seestrasse 1', '8000', 'Zürich', 'info@seeblick.example.ch', 'Paket Premium', 'Paket Premium, Laufzeit 01.01.2027 bis 31.12.2027', 120_000),
            $this->directory()->forDeal($deal->id()),
        );
    }

    /**
     * @return iterable<string, array{?string, ?string, string}>
     */
    public static function openPeriods(): iterable
    {
        yield 'only a start' => ['2027-01-01', null, 'Paket Standard, Laufzeit ab 01.01.2027'];
        yield 'only an end' => [null, '2027-12-31', 'Paket Standard, Laufzeit bis 31.12.2027'];
        yield 'no period' => [null, null, 'Paket Standard'];
    }

    #[DataProvider('openPeriods')]
    public function test_the_line_names_only_the_days_the_deal_has(?string $start, ?string $end, string $line): void
    {
        $deal = DealFactory::createOne([
            'package' => Package::Standard,
            'contractStartOn' => null === $start ? null : new \DateTimeImmutable($start),
            'contractEndOn' => null === $end ? null : new \DateTimeImmutable($end),
        ]);

        self::assertSame($line, $this->directory()->forDeal($deal->id())?->lineText);
    }

    public function test_a_deal_without_package_and_amount_gives_its_name_as_the_line_only(): void
    {
        $prefill = $this->directory()->forDeal(DealFactory::createOne(['name' => 'Bannerwerbung Frühling'])->id());

        self::assertNotNull($prefill);
        self::assertSame(['', 'Bannerwerbung Frühling', null], [$prefill->title, $prefill->lineText, $prefill->unitPriceRappen]);
    }

    public function test_a_confirmed_offer_gives_the_address_and_the_deal_gives_package_and_price(): void
    {
        $deal = $this->standardDeal();
        DealOfferFactory::new()->confirmed([
            OfferConfirmationField::InvoiceCompany->value => 'Muster Events AG',
            OfferConfirmationField::InvoiceStreet->value => 'Rechnungsweg 5',
            OfferConfirmationField::InvoicePostcode->value => '3000',
            OfferConfirmationField::InvoiceTown->value => 'Bern',
            OfferConfirmationField::InvoiceEmail->value => 'rechnung@muster.example.ch',
            OfferConfirmationField::Remark->value => 'Bitte erst im Februar.',
        ])->create(['deal' => $deal, 'package' => Package::Premium, 'amountRappen' => 120_000]);

        self::assertEquals(
            new InvoicePrefill($deal->company()->id(), $deal->id(), 'Muster Events AG', 'Rechnungsweg 5', '3000', 'Bern', 'rechnung@muster.example.ch', 'Paket Standard', 'Paket Standard', 90_000),
            $this->directory()->forDeal($deal->id()),
        );
    }

    /**
     * @return iterable<string, array{array<string, string>, array<string, string>}>
     */
    public static function singleAnswers(): iterable
    {
        yield 'company' => [[OfferConfirmationField::InvoiceCompany->value => 'Muster Events AG', OfferConfirmationField::InvoiceStreet->value => ' '], ['name' => 'Muster Events AG']];
        yield 'street' => [[OfferConfirmationField::InvoiceStreet->value => 'Rechnungsweg 5'], ['street' => 'Rechnungsweg 5']];
        yield 'postcode' => [[OfferConfirmationField::InvoicePostcode->value => '3000'], ['postcode' => '3000']];
        yield 'town' => [[OfferConfirmationField::InvoiceTown->value => 'Bern'], ['city' => 'Bern']];
        yield 'email' => [[OfferConfirmationField::InvoiceEmail->value => 'rechnung@muster.example.ch'], ['email' => 'rechnung@muster.example.ch']];
    }

    /**
     * @param array<string, string> $answers
     * @param array<string, string> $changed
     */
    #[DataProvider('singleAnswers')]
    public function test_a_field_the_venue_left_empty_comes_from_the_location(array $answers, array $changed): void
    {
        $deal = $this->standardDeal();
        $before = $this->directory()->forDeal($deal->id());
        self::assertNotNull($before);
        DealOfferFactory::new()->confirmed($answers)->create(['deal' => $deal]);

        $prefill = $this->directory()->forDeal($deal->id());

        self::assertNotNull($prefill);
        self::assertSame([...get_object_vars($before), ...$changed], get_object_vars($prefill));
    }

    public function test_an_offer_without_an_answer_or_a_confirmation_changes_nothing(): void
    {
        $deal = $this->standardDeal();
        $before = $this->directory()->forDeal($deal->id());
        self::assertNotNull($before);

        DealOfferFactory::new()->confirmed()->replaced()->create(['deal' => $deal]);
        self::assertEquals($before, $this->directory()->forDeal($deal->id()));

        $other = $this->standardDeal();
        $before = $this->directory()->forDeal($other->id());
        DealOfferFactory::createOne(['deal' => $other]);
        self::assertEquals($before, $this->directory()->forDeal($other->id()));
    }

    public function test_the_newest_confirmed_offer_counts(): void
    {
        $deal = $this->standardDeal();
        foreach (['2027-01-02' => 'Zweiter Januar AG', '2027-01-01' => 'Erster Januar AG'] as $day => $name) {
            self::mockTime($day.' 10:00:00 UTC');
            DealOfferFactory::new()->confirmed([OfferConfirmationField::InvoiceCompany->value => $name])->replaced()->create(['deal' => $deal]);
        }
        self::mockTime('2027-01-03 10:00:00 UTC');
        DealOfferFactory::createOne(['deal' => $deal]);

        self::assertSame('Zweiter Januar AG', $this->directory()->forDeal($deal->id())?->name);
    }

    public function test_the_prefill_of_a_location_ignores_the_offers_of_its_deals(): void
    {
        $deal = $this->standardDeal();
        $before = $this->ofCompany($deal->company());
        DealOfferFactory::new()->confirmed([OfferConfirmationField::InvoiceCompany->value => 'Muster Events AG'])->create(['deal' => $deal]);

        self::assertEquals($before, $this->ofCompany($deal->company()));
    }

    /**
     * @return iterable<string, array{string, string, array<string, int>, ?bool, int, string}>
     */
    public static function renewals(): iterable
    {
        // The deal's term, the notices (term end => next price), whether the renewal task is done (null = none), then the price and the term in the line.
        yield 'open task: the next term at its price' => ['2026-02-15', '2027-02-15', ['2027-02-15' => 150_000], false, 150_000, '15.02.2027 bis 15.02.2028'];
        yield 'rolled: the deal has the billed term' => ['2027-02-15', '2028-02-15', ['2027-02-15' => 150_000], false, 150_000, '15.02.2027 bis 15.02.2028'];
        yield 'rolled: the newest notice counts' => ['2027-02-15', '2028-02-15', ['2026-02-15' => 130_000, '2027-02-15' => 150_000], false, 150_000, '15.02.2027 bis 15.02.2028'];
        yield 'term corrected after the notice' => ['2026-02-15', '2027-03-15', ['2027-02-15' => 150_000], false, 150_000, '15.03.2027 bis 15.04.2028'];
        yield 'a notice after the end does not count' => ['2026-02-15', '2027-02-15', ['2027-03-15' => 150_000], false, 90_000, '15.02.2026 bis 15.02.2027'];
        yield 'task done' => ['2026-02-15', '2027-02-15', ['2027-02-15' => 150_000], true, 90_000, '15.02.2026 bis 15.02.2027'];
        yield 'no task' => ['2026-02-15', '2027-02-15', ['2027-02-15' => 150_000], null, 90_000, '15.02.2026 bis 15.02.2027'];
        yield 'no notice' => ['2026-02-15', '2027-02-15', [], false, 90_000, '15.02.2026 bis 15.02.2027'];
    }

    /**
     * @param array<string, int> $notices
     */
    #[DataProvider('renewals')]
    public function test_an_open_renewal_task_bills_the_term_of_the_notice(string $start, string $end, array $notices, ?bool $done, int $price, string $term): void
    {
        $deal = DealFactory::createOne([
            'package' => Package::Standard,
            'amountRappen' => 90_000,
            'contractStartOn' => new \DateTimeImmutable($start),
            'contractEndOn' => new \DateTimeImmutable($end),
        ]);
        foreach ($notices as $noticedEnd => $nextPrice) {
            RenewalFactory::new()->noticed($nextPrice)->create(['deal' => $deal, 'contractEndOn' => new \DateTimeImmutable($noticedEnd)]);
        }
        if (null !== $done) {
            $task = TaskFactory::new(['deal' => $deal, 'kind' => TaskKind::RenewalInvoice]);
            ($done ? $task->done(new \DateTimeImmutable()) : $task)->create();
        }

        $prefill = $this->directory()->forDeal($deal->id());

        self::assertNotNull($prefill);
        self::assertSame([$price, 'Paket Standard, Laufzeit '.$term], [$prefill->unitPriceRappen, $prefill->lineText]);
    }

    /**
     * @return iterable<string, array{Package, int, list<string>, int}>
     */
    public static function foundingYears(): iterable
    {
        // The deal's package and price, its invoices, then the price of the next one.
        yield 'no invoice yet' => [Package::Premium, 32_500, [], 32_500];
        yield 'only a draft' => [Package::Premium, 32_500, ['draft'], 32_500];
        yield 'the first one was cancelled' => [Package::Premium, 32_500, ['cancelled'], 32_500];
        yield 'the first year is billed' => [Package::Premium, 32_500, ['open'], 65_000];
        yield 'billed again after a cancelled one' => [Package::Standard, 12_500, ['cancelled', 'paid'], 25_000];
        yield 'a price of another kind stays' => [Package::Premium, 50_000, ['paid'], 50_000];
        yield 'half the price of the other package stays' => [Package::Standard, 32_500, ['paid'], 32_500];
    }

    /**
     * @param list<string> $invoices
     */
    #[DataProvider('foundingYears')]
    public function test_the_founding_price_is_for_the_first_invoice_only(Package $package, int $amount, array $invoices, int $price): void
    {
        $deal = DealFactory::createOne(['package' => $package, 'amountRappen' => $amount]);
        // Another deal's invoice says nothing about this one.
        BillingInvoiceFactory::new()->issued('ref-other', 'RE-other')->create(['dealId' => DealFactory::createOne()->id()]);
        foreach ($invoices as $index => $state) {
            $invoice = BillingInvoiceFactory::new()->withLines([new InvoiceLineInput('Paket', 1, $amount)]);
            $issued = $invoice->issued('ref-'.$index, 'RE-'.$index);
            $invoice = match ($state) {
                'draft' => $invoice,
                'open' => $issued,
                'paid' => $issued->paid(new \DateTimeImmutable('today')),
                'cancelled' => $issued->cancelled(),
                default => throw new \LogicException($state),
            };
            $invoice->create(['dealId' => $deal->id()]);
        }

        self::assertSame($price, $this->directory()->forDeal($deal->id())?->unitPriceRappen);
    }

    public function test_the_price_of_a_notice_stays_even_if_it_is_the_founding_one(): void
    {
        $end = new \DateTimeImmutable('2028-02-15');
        $deal = DealFactory::createOne(['package' => Package::Premium, 'amountRappen' => 32_500, 'contractStartOn' => new \DateTimeImmutable('2027-02-15'), 'contractEndOn' => $end]);
        BillingInvoiceFactory::new()->issued('ref-1', 'RE-1')->create(['dealId' => $deal->id()]);
        RenewalFactory::new()->noticed(32_500)->create(['deal' => $deal, 'contractEndOn' => $end]);
        TaskFactory::createOne(['deal' => $deal, 'kind' => TaskKind::RenewalInvoice]);

        self::assertSame(32_500, $this->directory()->forDeal($deal->id())?->unitPriceRappen);
    }

    public function test_an_unknown_or_malformed_id_gives_nothing(): void
    {
        $directory = $this->directory();

        foreach ([EntityId::generate(), 'keine-id', ''] as $id) {
            self::assertNull($directory->forCompany($id));
            self::assertNull($directory->forDeal($id));
        }
        // The id of the other record.
        self::assertNull($directory->forDeal($this->company('Seeblick')->id()));
    }

    public function test_the_picker_asks_the_lookup_of_the_crm(): void
    {
        self::assertSame('/admin/api/crm/companies', $this->directory()->lookupUrl());
    }

    /**
     * A deal whose Location has every detail of an invoice.
     */
    private function standardDeal(): Deal
    {
        return DealFactory::createOne([
            'company' => $this->company('Seeblick Events', legalName: 'Seeblick Events AG', address: 'Seestrasse 1, 8000 Zürich', email: 'info@seeblick.example.ch'),
            'package' => Package::Standard,
            'amountRappen' => 90_000,
        ]);
    }

    private function company(string $name, ?Venue $venue = null, ?string $legalName = null, ?string $address = null, ?string $email = null): Company
    {
        $factory = CompanyFactory::new();
        if (null !== $venue) {
            $factory = $factory->withVenue($venue);
        }
        $company = $factory->create(['name' => $name]);
        $company->changeLegalName($legalName);
        $company->changeAddress($address);
        $company->changeEmail($email);
        $this->em->flush();

        return $company;
    }

    private function venue(?string $legalName = null, ?string $billingAddress = null, ?string $street = null, bool $town = false): Venue
    {
        $venue = VenueFactory::new()->withoutLocation()->create();
        if ($town) {
            $place = repository(Town::class)->random();
            $venue->relocate($place, $place->zip(), $street, $place->lat(), $place->lng());
        }
        $venue->changeBilling($legalName, $billingAddress);
        $this->em->flush();

        return $venue;
    }

    private function ofCompany(Company $company): InvoicePrefill
    {
        $prefill = $this->directory()->forCompany($company->id());
        self::assertNotNull($prefill);

        return $prefill;
    }

    /**
     * @return array{string, string, string}
     */
    private function addressOf(Company $company): array
    {
        $prefill = $this->ofCompany($company);

        return [$prefill->street, $prefill->postcode, $prefill->city];
    }

    private function directory(): CustomerDirectory
    {
        $container = self::getContainer();
        $urls = $container->get(UrlGeneratorInterface::class);
        self::assertInstanceOf(UrlGeneratorInterface::class, $urls);
        $translator = $container->get(TranslatorInterface::class);
        self::assertInstanceOf(TranslatorInterface::class, $translator);

        return new InvoiceCustomerDirectory(
            new InvoicePrefillQuery($this->connection),
            $urls,
            $translator,
            new SwissFormatExtension(new LocaleSwitcher('de', [])),
        );
    }
}
