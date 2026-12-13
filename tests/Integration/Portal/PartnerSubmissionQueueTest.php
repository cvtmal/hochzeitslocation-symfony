<?php

declare(strict_types=1);

namespace App\Tests\Integration\Portal;

use App\Portal\ReadModel\PartnerSubmissionQueue;
use App\Portal\ReadModel\PartnerSubmissionRow;
use App\Portal\ValueObject\PartnerCategory;
use App\Portal\ValueObject\PartnerLinkState;
use App\Portal\ValueObject\PartnerStatus;
use App\Shared\Uid\EntityId;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Venues\ValueObject\VenueKind;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * PartnerSubmissionQueue (#84) against app_test: one status, newest first, paged; the count and one row's status.
 */
final class PartnerSubmissionQueueTest extends KernelTestCase
{
    use RollsBackDatabase {
        setUp as private openTransaction;
    }

    private PartnerSubmissionQueue $queue;

    protected function setUp(): void
    {
        $this->openTransaction();
        $queue = self::getContainer()->get(PartnerSubmissionQueue::class);
        self::assertInstanceOf(PartnerSubmissionQueue::class, $queue);
        $this->queue = $queue;
    }

    public function test_a_status_lists_its_rows_newest_first_with_every_field(): void
    {
        $regionId = $this->connection->fetchOne("SELECT id FROM regions WHERE slug = 'zuerich'");
        self::assertIsString($regionId);
        $older = $this->insert(['submitted_at' => '2026-12-10 09:00:00+00', 'category' => 'location', 'venue_kind' => 'castle', 'region_id' => $regionId]);
        $newer = $this->insert(['submitted_at' => '2026-12-12 09:00:00+00', 'link_state' => 'found', 'link_checked_at' => '2026-12-13 03:00:00+00']);
        $this->insert(['status' => 'approved']);

        $rows = $this->queue->byStatus(PartnerStatus::Submitted, 1);

        self::assertSame([$newer, $older], array_map(static fn (PartnerSubmissionRow $row): string => $row->id, $rows));
        [$first, $second] = $rows;
        self::assertSame('Blumen Muster', $first->name);
        self::assertSame('https://blumen-muster.ch', $first->website);
        self::assertSame('hallo@blumen-muster.ch', $first->email);
        self::assertSame(PartnerCategory::Floristik, $first->category);
        self::assertNull($first->venueKind);
        self::assertNull($first->regionName);
        self::assertSame('/media/partners/'.$newer.'-360.jpg', $first->logoUrl);
        self::assertSame(PartnerLinkState::Found, $first->linkState);
        self::assertEquals(new \DateTimeImmutable('2026-12-13 03:00:00+00'), $first->linkCheckedAt);
        self::assertEquals(new \DateTimeImmutable('2026-12-12 09:00:00+00'), $first->submittedAt);
        self::assertSame(PartnerStatus::Submitted, $first->status);
        self::assertSame(PartnerCategory::Location, $second->category);
        self::assertSame(VenueKind::Castle, $second->venueKind);
        self::assertSame('Zürich', $second->regionName);
        self::assertNull($second->linkState);
        self::assertNull($second->linkCheckedAt);
    }

    public function test_pages_hold_fifty_rows_and_the_count_is_per_status(): void
    {
        for ($i = 0; $i < PartnerSubmissionQueue::PER_PAGE + 1; ++$i) {
            $this->insert(['submitted_at' => \sprintf('2026-12-13 10:%02d:00+00', $i)]);
        }
        $this->insert(['status' => 'rejected']);

        self::assertCount(PartnerSubmissionQueue::PER_PAGE, $this->queue->byStatus(PartnerStatus::Submitted, 1));
        self::assertCount(1, $this->queue->byStatus(PartnerStatus::Submitted, 2));
        self::assertSame([], $this->queue->byStatus(PartnerStatus::Approved, 1));
        self::assertSame(PartnerSubmissionQueue::PER_PAGE + 1, $this->queue->count(PartnerStatus::Submitted));
        self::assertSame(1, $this->queue->count(PartnerStatus::Rejected));
        self::assertSame(0, $this->queue->count(PartnerStatus::Approved));
    }

    public function test_the_status_of_one_row_is_null_when_there_is_none(): void
    {
        $id = $this->insert(['status' => 'approved']);

        self::assertSame(PartnerStatus::Approved, $this->queue->status($id));
        self::assertNull($this->queue->status(EntityId::generate()));
        self::assertNull($this->queue->status('kein-uuid'));
    }

    /**
     * @param array<string, string> $values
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
            'submitted_at' => '2026-12-13 10:00:00+00',
        ]);

        return $id;
    }
}
