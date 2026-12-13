<?php

declare(strict_types=1);

namespace App\Tests\Integration\Cms;

use App\Cms\Command\DeleteGuide;
use App\Cms\Command\SaveAuthor;
use App\Cms\Command\SaveGuide;
use App\Cms\Exception\GuideNotFound;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Tests\Support\Http\RecordingHttpCachePurger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;

/**
 * DeleteGuide on the bus (#80): the guide goes, its author stays, the listings are purged and
 * the audit row names the guide by its slug.
 */
final class DeleteGuideHandlerTest extends KernelTestCase
{
    use RollsBackDatabase;

    public function test_a_guide_is_deleted_and_its_author_stays(): void
    {
        $authorId = $this->answer(new SaveAuthor(null, 'toni', 'Toni', null, null, null));
        self::assertIsString($authorId);
        $id = $this->answer(new SaveGuide(null, 'freie-trauung', null, null, 'Freie Trauung', null, 'Text', [], null, [], $authorId, null));
        self::assertIsString($id);
        $purges = $this->purger()->listings;

        $this->bus()->dispatch(new DeleteGuide($id, 'freie-trauung'));

        self::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM guides WHERE id = :id', ['id' => $id]));
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM authors WHERE id = :id', ['id' => $authorId]));
        self::assertSame($purges + 1, $this->purger()->listings);
        self::assertSame(
            [['command' => DeleteGuide::class, 'subject_id' => 'freie-trauung']],
            $this->connection->fetchAllAssociative("SELECT command, subject_id FROM admin_audit_log WHERE subject_type = 'guide' AND command = :command", ['command' => DeleteGuide::class]),
        );
    }

    public function test_an_unknown_guide_is_refused_without_a_purge(): void
    {
        $purges = $this->purger()->listings;

        foreach (['019b1a2c-0000-7000-8000-000000000001', 'no-uuid'] as $id) {
            try {
                $this->bus()->dispatch(new DeleteGuide($id, 'freie-trauung'));
                self::fail('The command should have been refused.');
            } catch (HandlerFailedException $failure) {
                self::assertInstanceOf(GuideNotFound::class, $failure->getPrevious());
                self::assertSame(GuideNotFound::forId($id)->getMessage(), $failure->getPrevious()->getMessage());
            }
        }

        self::assertSame($purges, $this->purger()->listings);
    }

    public function test_the_audit_subject_falls_back_to_the_id_without_a_slug(): void
    {
        self::assertSame('019b1a2c-0000-7000-8000-000000000001', (new DeleteGuide('019b1a2c-0000-7000-8000-000000000001', ''))->auditSubject()->id);
        self::assertSame('freie-trauung', (new DeleteGuide('019b1a2c-0000-7000-8000-000000000001', 'freie-trauung'))->auditSubject()->id);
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
