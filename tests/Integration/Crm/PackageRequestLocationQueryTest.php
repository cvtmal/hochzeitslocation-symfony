<?php

declare(strict_types=1);

namespace App\Tests\Integration\Crm;

use App\Crm\Entity\Company;
use App\Crm\ReadModel\PackageRequestLocationQuery;
use App\Factory\CompanyFactory;
use App\Factory\ContactFactory;
use App\Factory\VenueFactory;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Venues\Entity\Venue;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

/**
 * Where a package request lands (#67 D10, P1): the Location by its own or a contact's address, the
 * oldest when several have it, else the one Eintrag without a Location that has the inquiry address.
 */
final class PackageRequestLocationQueryTest extends KernelTestCase
{
    use Factories;
    use RollsBackDatabase;

    public function test_a_company_with_the_address_is_found_however_it_is_typed(): void
    {
        $company = $this->companyWithEmail('info@seeblick.example.ch');
        $this->companyWithEmail('info@anderswo.example.ch');

        self::assertSame($company->id(), $this->query()->companyIdByEmail('  Info@Seeblick.Example.ch '));
    }

    public function test_a_company_is_found_by_the_address_of_one_of_its_contacts(): void
    {
        $company = CompanyFactory::createOne();
        ContactFactory::createOne(['company' => $company, 'email' => 'laura@seeblick.example.ch']);
        ContactFactory::createOne(['email' => 'laura@anderswo.example.ch']);

        self::assertSame($company->id(), $this->query()->companyIdByEmail('Laura@Seeblick.example.ch'));
    }

    public function test_the_oldest_of_two_companies_wins_then_the_lower_id(): void
    {
        $first = CompanyFactory::createOne();
        ContactFactory::createOne(['company' => $first, 'email' => 'info@seeblick.example.ch']);
        $second = $this->companyWithEmail('info@seeblick.example.ch');
        $this->connection->executeStatement("UPDATE crm_companies SET created_at = '2020-01-01' WHERE id = ?", [$second->id()]);

        self::assertSame($second->id(), $this->query()->companyIdByEmail('info@seeblick.example.ch'));

        $this->connection->executeStatement("UPDATE crm_companies SET created_at = '2020-01-01' WHERE id = ?", [$first->id()]);

        self::assertSame(min($first->id(), $second->id()), $this->query()->companyIdByEmail('info@seeblick.example.ch'));
    }

    public function test_a_venue_address_stored_in_mixed_case_is_found(): void
    {
        $venue = $this->venueWithInquiryEmail('Info@Seeblick.Example.ch');
        $this->venueWithInquiryEmail('info@anderswo.example.ch');

        self::assertSame($venue->id(), $this->query()->unlinkedVenueIdByInquiryEmail(' info@seeblick.example.CH '));
    }

    public function test_two_venues_with_one_address_give_no_venue(): void
    {
        $this->venueWithInquiryEmail('info@seeblick.example.ch');
        $this->venueWithInquiryEmail('Info@Seeblick.example.ch');

        self::assertNull($this->query()->unlinkedVenueIdByInquiryEmail('info@seeblick.example.ch'));
    }

    public function test_two_venues_with_one_address_give_no_venue_even_when_one_has_a_company(): void
    {
        $this->venueWithInquiryEmail('info@seeblick.example.ch');
        CompanyFactory::new()->withVenue($this->venueWithInquiryEmail('info@seeblick.example.ch'))->create();

        self::assertNull($this->query()->unlinkedVenueIdByInquiryEmail('info@seeblick.example.ch'));
    }

    public function test_a_venue_that_has_a_company_gives_no_venue(): void
    {
        CompanyFactory::new()->withVenue($this->venueWithInquiryEmail('info@seeblick.example.ch'))->create();

        self::assertNull($this->query()->unlinkedVenueIdByInquiryEmail('info@seeblick.example.ch'));
    }

    public function test_an_unknown_or_blank_address_gives_nothing(): void
    {
        $this->companyWithEmail('info@seeblick.example.ch');
        ContactFactory::createOne(['email' => 'laura@seeblick.example.ch']);
        $this->venueWithInquiryEmail('info@seeblick.example.ch');
        // A venue without an address and a company without one must not answer a blank value.
        VenueFactory::new()->withoutLocation(null)->create();

        self::assertNull($this->query()->companyIdByEmail('niemand@seeblick.example.ch'));
        self::assertNull($this->query()->unlinkedVenueIdByInquiryEmail('niemand@seeblick.example.ch'));
        self::assertNull($this->query()->companyIdByEmail('  '));
        self::assertNull($this->query()->unlinkedVenueIdByInquiryEmail(''));
    }

    private function companyWithEmail(string $email): Company
    {
        return CompanyFactory::new()
            ->afterInstantiate(static fn (Company $company) => $company->changeEmail($email))
            ->create();
    }

    private function venueWithInquiryEmail(string $email): Venue
    {
        return VenueFactory::new()
            ->withoutLocation(null)
            ->afterInstantiate(static fn (Venue $venue) => $venue->changeContact(null, $email, null, null))
            ->create();
    }

    private function query(): PackageRequestLocationQuery
    {
        return new PackageRequestLocationQuery($this->connection);
    }
}
