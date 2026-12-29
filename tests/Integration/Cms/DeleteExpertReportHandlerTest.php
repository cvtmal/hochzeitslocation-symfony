<?php

declare(strict_types=1);

namespace App\Tests\Integration\Cms;

use App\Cms\Command\DeleteExpertReport;
use App\Cms\Command\SaveAuthor;
use App\Cms\Command\SaveExpertReport;
use App\Cms\Exception\ExpertReportNotFound;
use App\Factory\VenueFactory;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Tests\Support\Http\RecordingHttpCachePurger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Zenstruck\Foundry\Test\Factories;

/**
 * DeleteExpertReport on the bus (#22): the report goes, its author and venue stay, the listings and the venue's
 * page are purged and the audit row names the report by its slug.
 */
final class DeleteExpertReportHandlerTest extends KernelTestCase
{
    use Factories;
    use RollsBackDatabase;

    public function test_a_report_is_deleted_and_its_author_and_venue_stay(): void
    {
        $authorId = $this->answer(new SaveAuthor(null, 'toni', 'Toni', null, null, null));
        self::assertIsString($authorId);
        $venue = VenueFactory::createOne();
        $id = $this->answer(new SaveExpertReport(null, 'moschti', null, null, 'Moschti', null, 'Text', null, null, $venue->number(), $authorId, null));
        self::assertIsString($id);
        $purges = $this->purger()->listings;

        $this->bus()->dispatch(new DeleteExpertReport($id, 'moschti'));

        self::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM expert_reports WHERE id = :id', ['id' => $id]));
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM authors WHERE id = :id', ['id' => $authorId]));
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM venues WHERE id = :id', ['id' => $venue->id()]));
        self::assertSame($purges + 1, $this->purger()->listings);
        self::assertSame($venue->number(), array_last($this->purger()->venues));
        self::assertSame(
            [['command' => DeleteExpertReport::class, 'subject_id' => 'moschti']],
            $this->connection->fetchAllAssociative("SELECT command, subject_id FROM admin_audit_log WHERE subject_type = 'expert_report' AND command = :command", ['command' => DeleteExpertReport::class]),
        );
    }

    public function test_an_unknown_report_is_refused_without_a_purge(): void
    {
        $purges = $this->purger()->listings;

        foreach (['019b1a2c-0000-7000-8000-000000000001', 'no-uuid'] as $id) {
            try {
                $this->bus()->dispatch(new DeleteExpertReport($id, 'moschti'));
                self::fail('The command should have been refused.');
            } catch (HandlerFailedException $failure) {
                self::assertInstanceOf(ExpertReportNotFound::class, $failure->getPrevious());
                self::assertSame(ExpertReportNotFound::forId($id)->getMessage(), $failure->getPrevious()->getMessage());
            }
        }

        self::assertSame($purges, $this->purger()->listings);
    }

    public function test_the_audit_subject_falls_back_to_the_id_without_a_slug(): void
    {
        self::assertSame('019b1a2c-0000-7000-8000-000000000001', (new DeleteExpertReport('019b1a2c-0000-7000-8000-000000000001', ''))->auditSubject()->id);
        self::assertSame('moschti', (new DeleteExpertReport('019b1a2c-0000-7000-8000-000000000001', 'moschti'))->auditSubject()->id);
    }

    private function purger(): RecordingHttpCachePurger
    {
        $purger = self::getContainer()->get(RecordingHttpCachePurger::class);
        self::assertInstanceOf(RecordingHttpCachePurger::class, $purger);

        return $purger;
    }

    private function answer(object $command): mixed
    {
        return $this->bus()->dispatch($command)->last(HandledStamp::class)?->getResult();
    }

    private function bus(): MessageBusInterface
    {
        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);

        return $bus;
    }
}
