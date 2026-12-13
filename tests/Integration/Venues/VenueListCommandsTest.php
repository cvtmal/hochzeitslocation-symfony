<?php

declare(strict_types=1);

namespace App\Tests\Integration\Venues;

use App\Factory\VenueFactory;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Venues\Command\ChangeVenuePartners;
use App\Venues\Command\ChangeVenueWeddingPackages;
use App\Venues\Command\DeleteVenue;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\VenueStatus;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Zenstruck\Foundry\Test\Factories;

/**
 * The two lists of #70, Hochzeitspakete and Partner, through command.bus against app_test in a
 * rolled-back transaction: a whole list replaces the stored one at positions 1…n (the position
 * uniques are not deferrable, so the set removes and flushes first), an unchanged list keeps its
 * rows, the caps and row rules, and the cascade of a deleted venue.
 */
final class VenueListCommandsTest extends KernelTestCase
{
    use DispatchesVenueCommands;
    use Factories;
    use ImportsTownDataset;
    use RollsBackDatabase;

    public function test_packages_saved_reordered_and_shortened_twice_keep_positions_one_to_n(): void
    {
        $venue = VenueFactory::createOne();

        $this->savePackages($venue, [self::package('Apéro'), self::package('Hochzeit', 'flat', 8_000_00), self::package('Brunch')]);
        self::assertSame([[1, 'Apéro', 'per_guest'], [2, 'Hochzeit', 'flat'], [3, 'Brunch', 'per_guest']], $this->packageRows($venue));

        $this->savePackages($venue, [self::package('Brunch'), self::package('Apéro')]);
        self::assertSame([[1, 'Brunch', 'per_guest'], [2, 'Apéro', 'per_guest']], $this->packageRows($venue));

        $this->savePackages($venue, [self::package('Apéro')]);
        self::assertSame([[1, 'Apéro', 'per_guest']], $this->packageRows($venue));
        self::assertSame([$venue->number(), $venue->number(), $venue->number()], $this->purger()->venues);
        self::assertSame(0, $this->purger()->listings);
    }

    public function test_packages_store_every_field(): void
    {
        $venue = VenueFactory::createOne();

        $this->savePackages($venue, [['title' => 'Hochzeit', 'priceRappen' => 145_00, 'priceUnit' => 'per_guest', 'content' => 'Apéro, Menü, Wein.', 'minGuests' => 40]]);

        self::assertSame(
            [['position' => 1, 'title' => 'Hochzeit', 'price_rappen' => 14500, 'price_unit' => 'per_guest', 'content' => 'Apéro, Menü, Wein.', 'min_guests' => 40]],
            $this->connection->fetchAllAssociative('SELECT position, title, price_rappen, price_unit, content, min_guests FROM venue_wedding_packages WHERE venue_id = ?', [$venue->id()]),
        );
        self::assertEquals(
            [['command' => ChangeVenueWeddingPackages::class, 'changes' => ['changed' => ['packages']]]],
            $this->auditRows($venue->number()),
        );
    }

    public function test_an_unchanged_list_writes_no_row(): void
    {
        $venue = VenueFactory::createOne();
        $packages = [self::package('Apéro'), self::package('Brunch')];
        $partners = [self::partner('Blumen Muster'), self::partner('Foto Beispiel', 'photography', null)];
        $this->savePackages($venue, $packages);
        $this->savePartners($venue, $partners);
        $packageIds = $this->ids('venue_wedding_packages', $venue);
        $partnerIds = $this->ids('venue_partners', $venue);

        $this->savePackages($venue, $packages);
        $this->savePartners($venue, $partners);

        self::assertSame($packageIds, $this->ids('venue_wedding_packages', $venue));
        self::assertSame($partnerIds, $this->ids('venue_partners', $venue));
    }

    public function test_partners_saved_reordered_and_shortened_keep_positions_one_to_n(): void
    {
        $venue = VenueFactory::createOne();

        $this->savePartners($venue, [self::partner('Blumen Muster'), self::partner('Foto Beispiel', 'photography', null), self::partner('DJ Fiktiv', 'dj')]);
        $this->savePartners($venue, [self::partner('DJ Fiktiv', 'dj'), self::partner('Blumen Muster')]);

        self::assertSame(
            [
                ['position' => 1, 'category' => 'dj', 'name' => 'DJ Fiktiv', 'website' => 'https://example.ch'],
                ['position' => 2, 'category' => 'flowers_decor', 'name' => 'Blumen Muster', 'website' => 'https://example.ch'],
            ],
            $this->connection->fetchAllAssociative('SELECT position, category, name, website FROM venue_partners WHERE venue_id = ? ORDER BY position', [$venue->id()]),
        );
    }

    public function test_twenty_one_packages_are_refused(): void
    {
        $venue = VenueFactory::createOne();
        $packages = array_map(static fn (int $n): array => self::package('Paket '.$n), range(1, 21));

        $violation = $this->violation(new ChangeVenueWeddingPackages($venue->number(), $this->token($venue), ['packages'], $packages));

        self::assertSame('venue.error.too_many_wedding_packages', $violation->translationKey());
        self::assertSame('packages', $violation->field);
        self::assertSame([], $this->packageRows($venue));
    }

    public function test_thirty_one_partners_are_refused(): void
    {
        $venue = VenueFactory::createOne();
        $partners = array_map(static fn (int $n): array => self::partner('Partner '.$n), range(1, 31));

        $violation = $this->violation(new ChangeVenuePartners($venue->number(), $this->token($venue), ['partners'], $partners));

        self::assertSame('venue.error.too_many_partners', $violation->translationKey());
        self::assertSame(0, $this->rowCount('venue_partners', $venue));
    }

    public function test_a_package_without_a_title_is_refused(): void
    {
        $venue = VenueFactory::createOne();

        $violation = $this->violation(new ChangeVenueWeddingPackages($venue->number(), $this->token($venue), ['packages'], [self::package('   ')]));

        self::assertSame('venue.error.wedding_package_incomplete', $violation->translationKey());
        self::assertSame([], $this->packageRows($venue));
    }

    public function test_an_unknown_price_unit_is_an_invalid_argument(): void
    {
        $venue = VenueFactory::createOne();

        $this->assertInvalidArgument(new ChangeVenueWeddingPackages($venue->number(), $this->token($venue), ['packages'], [self::package('Apéro', 'per_table')]));
        self::assertSame([], $this->packageRows($venue));
    }

    public function test_an_unknown_partner_category_is_an_invalid_argument(): void
    {
        $venue = VenueFactory::createOne();

        $this->assertInvalidArgument(new ChangeVenuePartners($venue->number(), $this->token($venue), ['partners'], [self::partner('Konditorei Muster', 'bakery')]));
        self::assertSame(0, $this->rowCount('venue_partners', $venue));
    }

    /**
     * @return iterable<string, array{?string, string}>
     */
    public static function incompletePartners(): iterable
    {
        yield 'ftp website' => ['ftp://x', 'Blumen Muster'];
        yield 'website without scheme' => ['www.example.ch', 'Blumen Muster'];
        yield 'website above 500 characters' => ['https://example.ch/'.str_repeat('a', 490), 'Blumen Muster'];
        yield 'blank name' => [null, '  '];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('incompletePartners')]
    public function test_an_incomplete_partner_is_refused(?string $website, string $name): void
    {
        $venue = VenueFactory::createOne();

        $violation = $this->violation(new ChangeVenuePartners($venue->number(), $this->token($venue), ['partners'], [self::partner($name, 'flowers_decor', $website)]));

        self::assertSame('venue.error.partner_incomplete', $violation->translationKey());
        self::assertSame('partners', $violation->field);
        self::assertSame(0, $this->rowCount('venue_partners', $venue));
    }

    public function test_deleting_the_venue_deletes_its_lists(): void
    {
        $venue = VenueFactory::createOne(['status' => VenueStatus::Unpublished]);
        $this->savePackages($venue, [self::package('Apéro')]);
        $this->savePartners($venue, [self::partner('Blumen Muster')]);
        $this->em->clear();

        $this->dispatch(new DeleteVenue($venue->number(), $venue->name()));

        self::assertSame(0, $this->rowCount('venue_wedding_packages', $venue));
        self::assertSame(0, $this->rowCount('venue_partners', $venue));
    }

    /**
     * @return array{title: string, priceRappen: int, priceUnit: string, content: ?string, minGuests: ?int}
     */
    private static function package(string $title, string $unit = 'per_guest', int $priceRappen = 95_00): array
    {
        return ['title' => $title, 'priceRappen' => $priceRappen, 'priceUnit' => $unit, 'content' => null, 'minGuests' => null];
    }

    /**
     * @return array{category: string, name: string, website: ?string}
     */
    private static function partner(string $name, string $category = 'flowers_decor', ?string $website = 'https://example.ch'): array
    {
        return ['category' => $category, 'name' => $name, 'website' => $website];
    }

    /**
     * @param list<array{title: string, priceRappen: int, priceUnit: string, content: ?string, minGuests: ?int}> $packages
     */
    private function savePackages(Venue $venue, array $packages): void
    {
        $this->em->clear();
        $this->dispatch(new ChangeVenueWeddingPackages($venue->number(), $this->token($venue), ['packages'], $packages));
    }

    /**
     * @param list<array{category: string, name: string, website: ?string}> $partners
     */
    private function savePartners(Venue $venue, array $partners): void
    {
        $this->em->clear();
        $this->dispatch(new ChangeVenuePartners($venue->number(), $this->token($venue), ['partners'], $partners));
    }

    private function assertInvalidArgument(object $command): void
    {
        try {
            $this->dispatch($command);
            self::fail('The command should have failed.');
        } catch (HandlerFailedException $failure) {
            self::assertCount(1, $failure->getWrappedExceptions(\InvalidArgumentException::class));
        }
    }

    /**
     * @return list<array{int, string, string}> position, title, unit
     */
    private function packageRows(Venue $venue): array
    {
        return array_map(
            static fn (array $row): array => [(int) $row['position'], (string) $row['title'], (string) $row['price_unit']],
            $this->connection->fetchAllAssociative('SELECT position, title, price_unit FROM venue_wedding_packages WHERE venue_id = ? ORDER BY position', [$venue->id()]),
        );
    }

    /**
     * @return list<mixed>
     */
    private function ids(string $table, Venue $venue): array
    {
        return $this->connection->fetchFirstColumn("SELECT id FROM {$table} WHERE venue_id = ? ORDER BY position", [$venue->id()]);
    }

    private function rowCount(string $table, Venue $venue): int
    {
        return (int) $this->connection->fetchOne("SELECT count(*) FROM {$table} WHERE venue_id = ?", [$venue->id()]);
    }
}
