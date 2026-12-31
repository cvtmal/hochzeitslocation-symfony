<?php

declare(strict_types=1);

namespace App\Tests\Integration\Cms;

use App\Cms\ReadModel\TermOption;
use App\Cms\ReadModel\TermOptionsQuery;
use App\Venues\ValueObject\TermGroup;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class TermOptionsQueryTest extends KernelTestCase
{
    private TermOptionsQuery $query;
    private Connection $connection;

    protected function setUp(): void
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $this->connection = $connection;
        $this->query = new TermOptionsQuery($connection);
    }

    public function test_every_group_is_there_in_enum_order(): void
    {
        $byGroup = $this->query->byGroup();

        self::assertSame(array_map(static fn (TermGroup $group): string => $group->value, TermGroup::cases()), array_keys($byGroup));
        // 100 since #90 (TaxonomyTermsTest).
        self::assertSame(100, array_sum(array_map(\count(...), $byGroup)));
    }

    public function test_each_group_is_in_position_order(): void
    {
        foreach ($this->query->byGroup() as $group => $options) {
            $codes = $this->connection->fetchFirstColumn('SELECT code FROM taxonomy_terms WHERE term_group = ? ORDER BY position', [$group]);

            self::assertSame($codes, array_map(static fn (TermOption $option): string => $option->code, $options), $group);
        }
    }

    /** `taxonomy_terms.primary_position` stays as a column (#59 P8); the editor reads `position` only. */
    public function test_an_option_carries_its_code_and_nothing_else(): void
    {
        self::assertSame(['code'], array_keys(get_object_vars($this->query->byGroup()[TermGroup::Kind->value][0])));
    }

    public function test_it_reads_once_until_reset(): void
    {
        $first = $this->query->byGroup();
        $this->connection->beginTransaction();
        try {
            $this->connection->executeStatement("INSERT INTO taxonomy_terms (term_group, code, position) VALUES ('style', 'probe', 99)");

            self::assertEquals($first, $this->query->byGroup());
            $this->query->reset();
            self::assertNotEquals($first, $this->query->byGroup());
        } finally {
            $this->connection->rollBack();
        }
    }
}
