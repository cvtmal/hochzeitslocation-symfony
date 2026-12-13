<?php

declare(strict_types=1);

namespace App\Tests\Integration\Portal;

use App\Portal\ReadModel\PartnerCard;
use App\Portal\ReadModel\PartnerGroup;
use App\Portal\ReadModel\PartnerList;
use App\Portal\ValueObject\PartnerCategory;
use App\Shared\Uid\EntityId;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Venues\ValueObject\VenueKind;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * PartnerList (#84) against app_test: approved rows only, locations first, then the services in PartnerCategory
 * order, by name inside a group; the logo's 360 px sources; the newest approval.
 */
final class PartnerListTest extends KernelTestCase
{
    use RollsBackDatabase {
        setUp as private openTransaction;
    }

    private PartnerList $list;

    protected function setUp(): void
    {
        $this->openTransaction();
        $list = self::getContainer()->get(PartnerList::class);
        self::assertInstanceOf(PartnerList::class, $list);
        $this->list = $list;
    }

    public function test_only_approved_partners_are_listed_grouped_in_category_order_and_by_name(): void
    {
        $this->insert(['name' => 'Ölmühle Studio', 'category' => 'fotograf']);
        $this->insert(['name' => 'Atelier Licht', 'category' => 'fotograf']);
        $this->insert(['name' => 'Zauberblume', 'category' => 'floristik']);
        $this->insert(['name' => 'Schloss Muster', 'category' => 'location', 'venue_kind' => 'castle']);
        $this->insert(['name' => 'Eingereicht', 'category' => 'catering', 'status' => 'submitted']);
        $this->insert(['name' => 'Abgelehnt', 'category' => 'planung', 'status' => 'rejected']);

        $groups = $this->list->approvedByCategory();

        self::assertSame(
            [
                'location' => ['Schloss Muster'],
                'fotograf' => ['Atelier Licht', 'Ölmühle Studio'],
                'floristik' => ['Zauberblume'],
            ],
            array_merge(...array_map(static fn (PartnerGroup $group): array => [
                $group->category->value => array_map(static fn (PartnerCard $card): string => $card->name, $group->cards),
            ], $groups)),
        );
    }

    public function test_a_card_carries_website_kind_region_and_the_logo_at_360_in_every_stored_format(): void
    {
        $regionId = $this->connection->fetchOne("SELECT id FROM regions WHERE slug = 'zuerich'");
        self::assertIsString($regionId);
        $location = $this->insert([
            'category' => 'location',
            'venue_kind' => 'castle',
            'region_id' => $regionId,
            'logo' => '{"width":800,"height":300,"dominantColor":"#aabbcc","variants":{"widths":[360,640],"formats":["avif","webp","jpg"]}}',
        ]);
        $service = $this->insert(['name' => 'Zauberblume']);

        [$locations, $services] = $this->list->approvedByCategory();
        $card = $locations->cards[0];

        self::assertSame(PartnerCategory::Location, $locations->category);
        self::assertSame('https://blumen-muster.ch', $card->website);
        self::assertSame(VenueKind::Castle, $card->venueKind);
        self::assertSame('Zürich', $card->regionName);
        self::assertSame([
            'image/avif' => '/media/partners/'.$location.'-360.avif',
            'image/webp' => '/media/partners/'.$location.'-360.webp',
        ], $card->logoSources);
        self::assertSame('/media/partners/'.$location.'-360.jpg', $card->logoUrl);
        self::assertSame([360, 135], [$card->logoWidth, $card->logoHeight]);

        $plain = $services->cards[0];
        self::assertSame(PartnerCategory::Floristik, $services->category);
        self::assertNull($plain->venueKind);
        self::assertNull($plain->regionName);
        self::assertSame([], $plain->logoSources);
        self::assertSame('/media/partners/'.$service.'-360.jpg', $plain->logoUrl);
        self::assertSame([360, 180], [$plain->logoWidth, $plain->logoHeight]);
    }

    public function test_without_an_approved_partner_there_is_no_group_and_no_last_change(): void
    {
        $this->insert(['status' => 'submitted', 'decided_at' => null]);
        $this->insert(['status' => 'rejected', 'decided_at' => '2026-12-12 10:00:00+00']);

        self::assertSame([], $this->list->approvedByCategory());
        self::assertNull($this->list->lastChange());
    }

    public function test_the_last_change_is_the_newest_approval(): void
    {
        $this->insert(['decided_at' => '2026-12-01 10:00:00+00']);
        $this->insert(['decided_at' => '2026-12-05 10:00:00+00']);
        $this->insert(['status' => 'rejected', 'decided_at' => '2026-12-10 10:00:00+00']);

        self::assertEquals(new \DateTimeImmutable('2026-12-05 10:00:00+00'), $this->list->lastChange());
    }

    /**
     * An approved floristry partner unless `$values` says otherwise.
     *
     * @param array<string, string|null> $values
     */
    private function insert(array $values = []): string
    {
        $id = EntityId::generate();
        $this->connection->insert('partner_submissions', $values + [
            'id' => $id,
            'name' => 'Blumen Muster',
            'website' => 'https://blumen-muster.ch',
            'email' => 'hallo@blumen-muster.ch',
            'category' => 'floristik',
            'logo' => '{"width":400,"height":200,"dominantColor":"#aabbcc","variants":{"widths":[360],"formats":["jpg"]}}',
            'logo_extension' => 'png',
            'status' => 'approved',
            'submitted_at' => '2026-11-30 10:00:00+00',
            'decided_at' => '2026-12-01 10:00:00+00',
        ]);

        return $id;
    }
}
