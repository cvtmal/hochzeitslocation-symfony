<?php

declare(strict_types=1);

namespace App\Tests\Integration\Portal;

use App\Portal\Command\ApprovePartnerSubmission;
use App\Portal\Command\RejectPartnerSubmission;
use App\Portal\Exception\PartnerSubmissionNotFound;
use App\Shared\Uid\EntityId;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Tests\Support\Http\RecordingHttpCachePurger;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * ApprovePartnerSubmission and RejectPartnerSubmission (#84, R-51): the status, the decision time, the audit row,
 * and a listings purge only when the set of partners on /partner changes.
 */
final class DecidePartnerSubmissionTest extends KernelTestCase
{
    use RollsBackDatabase {
        setUp as private openTransaction;
    }

    private RecordingHttpCachePurger $purger;

    protected function setUp(): void
    {
        $this->openTransaction();
        $purger = self::getContainer()->get(RecordingHttpCachePurger::class);
        self::assertInstanceOf(RecordingHttpCachePurger::class, $purger);
        $this->purger = $purger;
        $this->purger->listings = 0;
    }

    /**
     * @return iterable<string, array{string, 'approve'|'reject', string, int}>
     */
    public static function transitions(): iterable
    {
        yield 'approve a submitted one' => ['submitted', 'approve', 'approved', 1];
        yield 'approve a rejected one' => ['rejected', 'approve', 'approved', 1];
        yield 'reject an approved one' => ['approved', 'reject', 'rejected', 1];
        yield 'reject a submitted one' => ['submitted', 'reject', 'rejected', 0];
    }

    #[DataProvider('transitions')]
    public function test_a_decision_sets_status_and_time_and_purges_only_on_a_public_change(string $from, string $action, string $to, int $purges): void
    {
        $id = $this->insert($from);

        $this->bus()->dispatch('approve' === $action ? new ApprovePartnerSubmission($id) : new RejectPartnerSubmission($id));

        $row = $this->connection->fetchAssociative('SELECT status, decided_at FROM partner_submissions WHERE id = ?', [$id]);
        self::assertIsArray($row);
        self::assertSame($to, $row['status']);
        self::assertNotNull($row['decided_at']);
        self::assertSame($purges, $this->purger->listings);
    }

    public function test_a_second_decision_the_same_way_changes_nothing_and_purges_nothing(): void
    {
        $id = $this->insert('approved');
        $before = $this->connection->fetchAssociative('SELECT * FROM partner_submissions WHERE id = ?', [$id]);

        $this->bus()->dispatch(new ApprovePartnerSubmission($id));

        self::assertSame($before, $this->connection->fetchAssociative('SELECT * FROM partner_submissions WHERE id = ?', [$id]));
        self::assertSame(0, $this->purger->listings);
    }

    public function test_each_decision_writes_an_audit_row(): void
    {
        $id = $this->insert('submitted');

        $this->bus()->dispatch(new ApprovePartnerSubmission($id));
        $this->bus()->dispatch(new RejectPartnerSubmission($id));

        $rows = $this->connection->fetchAllAssociative("SELECT subject_id, changes FROM admin_audit_log WHERE subject_type = 'partner_submission' ORDER BY changes::text");
        self::assertSame([
            ['subject_id' => $id, 'changes' => '{"status": "approved"}'],
            ['subject_id' => $id, 'changes' => '{"status": "rejected"}'],
        ], $rows);
    }

    public function test_an_unknown_id_is_not_found(): void
    {
        foreach ([new ApprovePartnerSubmission(EntityId::generate()), new RejectPartnerSubmission('kein-uuid')] as $command) {
            try {
                $this->bus()->dispatch($command);
                self::fail('An unknown partner submission was decided.');
            } catch (HandlerFailedException $failure) {
                self::assertInstanceOf(PartnerSubmissionNotFound::class, $failure->getPrevious());
            }
        }

        self::assertSame(0, (int) $this->connection->fetchOne("SELECT count(*) FROM admin_audit_log WHERE subject_type = 'partner_submission'"));
    }

    private function insert(string $status): string
    {
        $id = EntityId::generate();
        $this->connection->insert('partner_submissions', [
            'id' => $id,
            'name' => 'Blumen Muster',
            'website' => 'https://blumen-muster.ch',
            'email' => 'hallo@blumen-muster.ch',
            'category' => 'floristik',
            'logo' => '{"width":400,"height":200,"dominantColor":"#aabbcc","variants":{"widths":[360],"formats":["jpg"]}}',
            'logo_extension' => 'png',
            'status' => $status,
            'submitted_at' => '2026-12-13 10:00:00+00',
            'decided_at' => 'submitted' === $status ? null : '2026-12-13 11:00:00+00',
        ]);

        return $id;
    }

    private function bus(): MessageBusInterface
    {
        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);

        return $bus;
    }
}
