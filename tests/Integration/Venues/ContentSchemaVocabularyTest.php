<?php

declare(strict_types=1);

namespace App\Tests\Integration\Venues;

use App\Geo\ValueObject\Canton;
use App\Venues\ContentFormat;
use App\Venues\ValueObject\Award;
use App\Venues\ValueObject\Catering;
use App\Venues\ValueObject\ContactSalutation;
use App\Venues\ValueObject\Package;
use App\Venues\ValueObject\PartnerCategory;
use App\Venues\ValueObject\PartyAllowed;
use App\Venues\ValueObject\PriceLevel;
use App\Venues\ValueObject\PriceUnit;
use App\Venues\ValueObject\Seating;
use App\Venues\ValueObject\TermGroup;
use App\Venues\ValueObject\VenueKind;
use App\Venues\ValueObject\VenueStatus;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The enums of docs/content-format.schema.json equal the PHP enums and the taxonomy_terms
 * rows, in the same order, so the content format cannot drift from the vocabulary.
 */
final class ContentSchemaVocabularyTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{string, class-string<\BackedEnum>}>
     */
    public static function enums(): iterable
    {
        yield 'package' => ['properties.package.enum', Package::class];
        yield 'award' => ['properties.award.enum', Award::class];
        yield 'main kind' => ['properties.main_kind.enum', VenueKind::class];
        yield 'status' => ['properties.status.enum', VenueStatus::class];
        yield 'catering' => ['properties.catering.enum', Catering::class];
        yield 'contact salutation' => ['properties.contact.properties.salutation.enum', ContactSalutation::class];
        yield 'seating' => ['properties.rooms.items.properties.seating.propertyNames.enum', Seating::class];
        yield 'price level' => ['properties.price_level.enum', PriceLevel::class];
        yield 'party' => ['properties.party.properties.allowed.enum', PartyAllowed::class];
        yield 'canton' => ['properties.address.properties.canton.enum', Canton::class];
        yield 'price unit' => ['properties.wedding_packages.items.properties.price_unit.enum', PriceUnit::class];
        yield 'partner category' => ['properties.partners.items.properties.category.enum', PartnerCategory::class];
    }

    /**
     * @param class-string<\BackedEnum> $enum
     */
    #[DataProvider('enums')]
    public function test_schema_enum_lists_the_php_enum_values(string $path, string $enum): void
    {
        $values = array_values(array_filter((array) self::at($path), static fn (mixed $value): bool => null !== $value));

        self::assertSame(array_map(static fn (\BackedEnum $case): string => (string) $case->value, $enum::cases()), $values);
    }

    public function test_term_groups_and_codes_equal_taxonomy_terms(): void
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $terms = self::at('properties.terms.properties');
        self::assertInstanceOf(\stdClass::class, $terms);

        self::assertSame(array_map(static fn (TermGroup $group): string => $group->value, TermGroup::cases()), array_keys(get_object_vars($terms)));
        foreach (TermGroup::cases() as $group) {
            $codes = $connection->fetchFirstColumn('SELECT code FROM taxonomy_terms WHERE term_group = ? ORDER BY position', [$group->value]);

            self::assertSame($codes, self::at('properties.terms.properties.'.$group->value.'.items.enum'), $group->value);
        }
        self::assertSame(self::at('properties.terms.properties.setting.items.enum'), self::at('properties.main_terms.properties.setting.enum'));
        self::assertSame(self::at('properties.main_kind.enum'), self::at('properties.terms.properties.kind.items.enum'));
        self::assertSame(3, self::at('properties.terms.properties.kind.maxItems'));
        // P-10 (#83): one usage per venue, as uk_venue_terms_venue_id_usage.
        self::assertSame(1, self::at('properties.terms.properties.usage.maxItems'));
        $main = self::at('properties.main_terms.properties');
        self::assertInstanceOf(\stdClass::class, $main);
        self::assertSame(['setting'], array_keys(get_object_vars($main)));
    }

    public function test_key_patterns_equal_the_php_pattern(): void
    {
        self::assertSame(trim(ContentFormat::KEY_PATTERN, '/'), self::at('properties.rooms.items.properties.key.pattern'));
    }

    private static function at(string $path): mixed
    {
        $node = json_decode((string) file_get_contents(\dirname(__DIR__, 3).'/'.ContentFormat::SCHEMA_FILE), flags: \JSON_THROW_ON_ERROR);
        foreach (explode('.', $path) as $segment) {
            \assert($node instanceof \stdClass);
            $node = $node->{$segment};
        }

        return $node;
    }
}
