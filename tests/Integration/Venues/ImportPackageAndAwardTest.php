<?php

declare(strict_types=1);

namespace App\Tests\Integration\Venues;

use App\Venues\Command\ChangeVenuePackage;
use App\Venues\Command\GrantVenuePackage;
use App\Venues\Event\PaidPackageSet;
use App\Venues\ValueObject\Award;
use App\Venues\ValueObject\Package;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * `package` and `award` through app:venues:import (#65, D10): both keys are optional. A new venue without them is
 * Gratis without an award; an existing venue changes only by a key the folder holds, so a paid package never falls
 * to Gratis through an import, not with --overwrite-cms-edits either. The import is not a sale: it fires no
 * PaidPackageSet. A folder that still holds `tier:` fails the schema.
 */
final class ImportPackageAndAwardTest extends KernelTestCase
{
    use RunsContentImport;

    private const string KEY = 'schloss-paket';

    public function test_a_new_venue_without_the_keys_is_free_without_an_award(): void
    {
        $this->content->venue(self::KEY);

        $this->assertImports();

        self::assertSame(['free', null, 3], $this->pair());
    }

    public function test_a_new_venue_takes_the_keys_of_its_folder(): void
    {
        $this->content->venue(self::KEY, ['package' => 'standard', 'award' => 'beliebte_location']);

        $this->assertImports();

        self::assertSame(['standard', 'beliebte_location', 2], $this->pair());
    }

    public function test_a_new_venue_with_only_an_award_is_free(): void
    {
        $this->content->venue(self::KEY, ['award' => 'empfehlung']);

        $this->assertImports();

        self::assertSame(['free', 'empfehlung', 3], $this->pair());
    }

    public function test_an_absent_key_leaves_a_premium_venue_alone_also_under_overwrite(): void
    {
        $this->content->venue(self::KEY);
        $this->assertImports();
        $this->setByStaff(Package::Premium, Award::Empfehlung);
        self::assertNotNull($this->venueRow(self::KEY)['cms_edited_at'] ?? null);
        $this->content->change(self::KEY, ['capacity' => ['max' => 200]]);

        $this->assertImports(['--overwrite-cms-edits' => true]);

        self::assertStringContainsString('updated    '.self::KEY, $this->display());
        $row = $this->venueRow(self::KEY);
        self::assertIsArray($row);
        self::assertSame([200, null], [$row['capacity_max'], $row['cms_edited_at']], 'the folder was applied');
        self::assertSame(['premium', 'empfehlung', 1], $this->pair());
    }

    public function test_an_absent_key_leaves_an_unedited_venue_alone(): void
    {
        $this->content->venue(self::KEY, ['package' => 'premium', 'award' => 'empfehlung']);
        $this->assertImports();
        $this->content->change(self::KEY, ['package' => null, 'award' => null, 'capacity' => ['max' => 200]]);

        $this->assertImports();

        self::assertStringContainsString('updated    '.self::KEY, $this->display());
        self::assertSame(['premium', 'empfehlung', 1], $this->pair());
    }

    /**
     * Issue #23: the grant stamps no `cms_edited_at`, so the next import applies the folder; the venue stays
     * Premium and granted when the folder names no package, and also when it names an award only.
     */
    public function test_a_granted_package_survives_an_import(): void
    {
        $this->content->venue(self::KEY);
        $this->assertImports();
        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);
        $bus->dispatch(new GrantVenuePackage($this->venueNumber(self::KEY), Package::Premium));
        $this->em->clear();
        self::assertNull($this->venueRow(self::KEY)['cms_edited_at'] ?? null);

        $this->content->change(self::KEY, ['capacity' => ['max' => 200]]);
        $this->assertImports();

        self::assertStringContainsString('updated    '.self::KEY, $this->display());
        self::assertSame(['premium', null, 1], $this->pair());
        self::assertTrue($this->venueRow(self::KEY)['package_granted'] ?? null);

        $this->content->change(self::KEY, ['award' => 'empfehlung']);
        $this->assertImports();

        self::assertSame(['premium', 'empfehlung', 1], $this->pair());
        self::assertTrue($this->venueRow(self::KEY)['package_granted'] ?? null);
    }

    /**
     * A package the folder names is what the venue has: it is no longer the granted one.
     */
    public function test_a_package_in_the_folder_replaces_a_granted_one(): void
    {
        $this->content->venue(self::KEY);
        $this->assertImports();
        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);
        $bus->dispatch(new GrantVenuePackage($this->venueNumber(self::KEY), Package::Premium));
        $this->em->clear();

        $this->content->change(self::KEY, ['package' => 'standard']);
        $this->assertImports();

        self::assertSame(['standard', null, 2], $this->pair());
        self::assertFalse($this->venueRow(self::KEY)['package_granted'] ?? null);
    }

    public function test_a_present_key_changes_an_existing_venue(): void
    {
        $this->content->venue(self::KEY);
        $this->assertImports();
        $this->setByStaff(Package::Premium, Award::Empfehlung);
        $this->content->change(self::KEY, ['package' => 'standard', 'award' => 'beliebte_location']);

        $this->assertImports(['--overwrite-cms-edits' => true]);

        self::assertStringContainsString('updated    '.self::KEY, $this->display());
        self::assertSame(['standard', 'beliebte_location', 2], $this->pair());
    }

    public function test_each_key_changes_on_its_own(): void
    {
        $this->content->venue(self::KEY, ['package' => 'premium', 'award' => 'empfehlung']);
        $this->assertImports();

        $this->content->change(self::KEY, ['package' => 'free', 'award' => null]);
        $this->assertImports();
        self::assertSame(['free', 'empfehlung', 3], $this->pair(), 'the package alone: the award stays');

        $this->content->change(self::KEY, ['package' => null, 'award' => 'beliebte_location']);
        $this->assertImports();
        self::assertSame(['free', 'beliebte_location', 3], $this->pair(), 'the award alone: the package stays');
    }

    public function test_the_import_fires_no_paid_package_event(): void
    {
        $fired = 0;
        $events = self::getContainer()->get(EventDispatcherInterface::class);
        self::assertInstanceOf(EventDispatcherInterface::class, $events);
        $events->addListener(PaidPackageSet::class, static function () use (&$fired): void {
            ++$fired;
        });

        $this->content->venue(self::KEY, ['package' => 'standard']);
        $this->assertImports();
        $this->content->change(self::KEY, ['package' => 'premium']);
        $this->assertImports();

        self::assertSame(['premium', null, 1], $this->pair());
        self::assertSame(0, $fired);
        self::assertSame(0, $this->rows('crm_tasks'));
    }

    public function test_a_folder_that_still_holds_a_tier_fails_the_schema(): void
    {
        $this->content->venue(self::KEY, ['tier' => 'premium']);

        self::assertSame(Command::FAILURE, $this->import(), $this->display());

        self::assertStringContainsString(self::KEY.': /: Unknown properties: tier', $this->display());
        self::assertFalse($this->venueRow(self::KEY));
    }

    public function test_an_award_without_a_value_fails_the_schema(): void
    {
        $this->content->rawYaml(self::KEY, "name: Schloss Paket\naward: null\nstatus: unpublished\ncapacity: {max: 120}\ntranslations: {de: {summary: Kurz.}}\n");

        self::assertSame(Command::FAILURE, $this->import(), $this->display());

        self::assertStringContainsString(self::KEY.': /award:', $this->display());
        self::assertFalse($this->venueRow(self::KEY));
    }

    /**
     * @param array<string, mixed> $options
     */
    private function assertImports(array $options = []): void
    {
        self::assertSame(Command::SUCCESS, $this->import($options), $this->display());
    }

    /**
     * The CMS card "Paket", as staff save it: the command stamps `cms_edited_at`.
     */
    private function setByStaff(Package $package, ?Award $award): void
    {
        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);

        $bus->dispatch(new ChangeVenuePackage($this->venueNumber(self::KEY), $package, $award));
        $this->em->clear();
    }

    /**
     * @return array{mixed, mixed, mixed} package, award, package_rank
     */
    private function pair(): array
    {
        $row = $this->venueRow(self::KEY);
        self::assertIsArray($row);

        return [$row['package'], $row['award'], $row['package_rank']];
    }
}
