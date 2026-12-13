<?php

declare(strict_types=1);

namespace App\Tests\Integration\Cms;

use App\Factory\VenueFactory;
use App\Tests\Support\Admin\RollsBackDatabase;
use Doctrine\DBAL\Exception\DriverException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

/**
 * The constraints of curated_list_entries (#81), proven with raw SQL inside a rolled-back
 * transaction. test_every_constraint_has_a_rejection_case() fails for a new constraint
 * without a case here.
 */
final class CuratedListSchemaTest extends KernelTestCase
{
    use Factories;
    use RollsBackDatabase;

    private const INSERT = "INSERT INTO curated_list_entries (id, venue_id, position, text) VALUES (%s, %s, %d, '%s')";

    /**
     * Each case runs after two entries exist: the first venue at position 1 (id :first),
     * the second at position 2. `:free` is a venue without an entry.
     *
     * @return iterable<string, array{string, string}>
     */
    public static function rejections(): iterable
    {
        yield 'an id twice' => ['pk_curated_list_entries', \sprintf(self::INSERT, '(SELECT id FROM curated_list_entries WHERE position = 1)', ':free', 3, 'Text')];
        yield 'a venue twice' => ['uk_curated_list_entries_venue_id', \sprintf(self::INSERT, 'uuidv7()', ':first', 3, 'Text')];
        yield 'a position twice' => ['uk_curated_list_entries_position', \sprintf(self::INSERT, 'uuidv7()', ':free', 2, 'Text')];
        yield 'position zero' => ['chk_curated_list_entries_position', \sprintf(self::INSERT, 'uuidv7()', ':free', 0, 'Text')];
        yield 'a negative position' => ['chk_curated_list_entries_position', \sprintf(self::INSERT, 'uuidv7()', ':free', -1, 'Text')];
        yield 'an empty text' => ['chk_curated_list_entries_text', \sprintf(self::INSERT, 'uuidv7()', ':free', 3, '')];
        yield 'a text of spaces' => ['chk_curated_list_entries_text', \sprintf(self::INSERT, 'uuidv7()', ':free', 3, '   ')];
        yield 'a text over 2000 characters' => ['chk_curated_list_entries_text', \sprintf(self::INSERT, 'uuidv7()', ':free', 3, str_repeat('ä', 2001))];
        yield 'an unknown venue' => ['fk_curated_list_entries_venue_id', \sprintf(self::INSERT, 'uuidv7()', 'uuidv7()', 3, 'Text')];
    }

    #[DataProvider('rejections')]
    public function test_constraint_rejects(string $constraint, string $statement): void
    {
        $venues = $this->twoEntries();
        $statement = strtr($statement, [':first' => "'".$venues['first']."'", ':free' => "'".$venues['free']."'"]);

        try {
            $this->connection->executeStatement($statement);
            self::fail(\sprintf('The statement should violate %s.', $constraint));
        } catch (DriverException $exception) {
            self::assertStringContainsString('"'.$constraint.'"', $exception->getMessage());
        }
    }

    public function test_valid_values_are_accepted_and_stamped(): void
    {
        $venues = $this->twoEntries();

        self::assertSame(1, (int) $this->connection->executeStatement(\sprintf(self::INSERT, 'uuidv7()', "'".$venues['free']."'", 32767, str_repeat('ä', 2000))));
        self::assertTrue($this->connection->fetchOne('SELECT bool_and(created_at IS NOT NULL AND updated_at IS NOT NULL) FROM curated_list_entries'));
    }

    public function test_deleting_the_venue_removes_its_entry(): void
    {
        $venues = $this->twoEntries();

        $this->connection->delete('venues', ['id' => $venues['first']]);

        self::assertSame([2], array_map(intval(...), $this->connection->fetchFirstColumn('SELECT position FROM curated_list_entries')));
    }

    public function test_every_constraint_has_a_rejection_case(): void
    {
        $names = $this->connection->fetchFirstColumn(
            "SELECT conname FROM pg_constraint WHERE conrelid::regclass::text = 'curated_list_entries' AND contype IN ('c', 'u', 'f', 'p')",
        );
        $tested = array_values(array_unique(array_map(static fn (array $case): string => $case[0], iterator_to_array(self::rejections()))));

        self::assertNotEmpty($names);
        foreach ($names as $name) {
            self::assertContains($name, $tested, $name.' has no rejection case');
        }
        foreach ($tested as $name) {
            self::assertContains($name, $names, $name.' is not a constraint of this table');
        }
    }

    /**
     * @return array{first: string, free: string}
     */
    private function twoEntries(): array
    {
        $first = VenueFactory::new()->withoutLocation(null)->create()->id();
        $second = VenueFactory::new()->withoutLocation(null)->create()->id();
        $free = VenueFactory::new()->withoutLocation(null)->create()->id();
        $this->connection->executeStatement(\sprintf(self::INSERT, 'uuidv7()', "'".$first."'", 1, 'Erster Text'));
        $this->connection->executeStatement(\sprintf(self::INSERT, 'uuidv7()', "'".$second."'", 2, 'Zweiter Text'));

        return ['first' => $first, 'free' => $free];
    }
}
