<?php

declare(strict_types=1);

namespace App\Tests\Integration\Contributions;

use App\Contributions\Command\AnnounceVideo;
use App\Contributions\Command\AppendPiece;
use App\Contributions\Entity\Invitation;
use App\Contributions\Exception\SubmissionClosed;
use App\Contributions\Exception\UploadLimitReached;
use App\Contributions\Exception\VideoNotFound;
use App\Contributions\FileStore;
use App\Contributions\ValueObject\FileKind;
use App\Contributions\ValueObject\UploadProgress;
use App\Factory\InvitationFactory;
use App\Factory\QuestionnaireSubmissionFactory;
use App\Factory\StoredFileFactory;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Tests\Support\Contributions\QuestionnaireFiles;
use App\Tests\Support\Media\MediaFiles;
use App\Tests\Support\Media\TestImages;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Zenstruck\Foundry\Test\Factories;

/**
 * A video in pieces: announcing and appending (#105, R-92, R-98).
 */
final class VideoCommandsTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use RollsBackDatabase {
        setUp as private beginTransaction;
        tearDown as private rollBackTransaction;
    }

    private const int GB = 1_000_000_000;

    private string $uploads;

    protected function setUp(): void
    {
        $this->beginTransaction();
        $this->uploads = sys_get_temp_dir().'/video-commands-'.uniqid();
    }

    protected function tearDown(): void
    {
        MediaFiles::removeDirectory($this->uploads);
        $this->rollBackTransaction();
    }

    public function test_a_video_announced_again_continues_where_it_stopped(): void
    {
        $id = $this->invitation()->id();
        $long = str_repeat('ü', 300).'.mp4';
        $first = $this->announce($id, $long, 100);
        self::assertSame(0, $first->received);
        $received = $this->append($id, $first->id, 0, QuestionnaireFiles::mp4())->received;

        $again = $this->announce($id, $long, 100);

        self::assertSame([$first->id, $received], [$again->id, $again->received]);
        self::assertNotSame($first->id, $this->announce($id, $long, 101)->id);
        self::assertNotSame($first->id, $this->announce($id, 'anderer.mp4', 100)->id);
        self::assertCount(3, $this->rows($id));
    }

    public function test_the_eleventh_video_is_refused_and_unfinished_ones_count(): void
    {
        $invitation = $this->invitation();
        StoredFileFactory::new()->video(1000, 0)->many(9)->create(['invitation' => $invitation]);

        $this->announce($invitation->id(), 'zehn.mp4', 1000);
        $this->assertRefused('contributions.file.limit_videos', new AnnounceVideo($invitation->id(), 'elf.mp4', 1000));

        self::assertCount(10, $this->rows($invitation->id()));
    }

    public function test_a_video_has_at_most_2_gb_and_at_least_one_byte(): void
    {
        $id = $this->invitation()->id();

        $this->assertRefused('contributions.file.video_too_large', new AnnounceVideo($id, 'a.mp4', 2 * self::GB + 1));
        $this->assertRefused('contributions.file.video_type', new AnnounceVideo($id, 'a.mp4', 0));
        self::assertSame([], $this->rows($id));

        $this->announce($id, 'a.mp4', 2 * self::GB);
        self::assertCount(1, $this->rows($id));
    }

    public function test_more_than_12_gb_in_all_is_refused_before_the_bytes_arrive(): void
    {
        $invitation = $this->invitation();
        StoredFileFactory::new()->video(2 * self::GB, 0)->many(5)->create(['invitation' => $invitation]);
        StoredFileFactory::createOne(['invitation' => $invitation, 'size' => self::GB]);

        $this->assertRefused('contributions.file.limit_total', new AnnounceVideo($invitation->id(), 'a.mp4', self::GB + 1));
        $this->announce($invitation->id(), 'a.mp4', self::GB);

        self::assertCount(7, $this->rows($invitation->id()));
    }

    public function test_the_last_piece_completes_the_video(): void
    {
        self::mockTime('2027-01-02 10:00:00 UTC');
        $id = $this->invitation()->id();
        $bytes = QuestionnaireFiles::mp4().str_repeat('film', 20);
        $video = $this->announce($id, 'Fest.mp4', \strlen($bytes))->id;

        self::assertSame(50, $this->append($id, $video, 0, substr($bytes, 0, 50))->received);
        self::assertNull($this->rows($id)[0]['completed_at']);
        self::assertSame(\strlen($bytes), $this->append($id, $video, 50, substr($bytes, 50))->received);

        $row = $this->rows($id)[0];
        self::assertSame('2027-01-02', substr((string) $row['completed_at'], 0, 10));
        self::assertSame(['Fest.mp4', $video.'.mp4', 'video/mp4'], [$row['original_name'], $row['stored_name'], $row['mime_type']]);
        self::assertStringEqualsFile($this->path($id, $row), $bytes);
        self::assertSame('2027-01-02', substr((string) $this->connection->fetchOne('SELECT last_activity_at FROM contribution_invitations WHERE id = ?', [$id]), 0, 10));
    }

    public function test_a_file_never_outgrows_what_was_announced(): void
    {
        $id = $this->invitation()->id();
        $video = $this->announce($id, 'a.mp4', 40)->id;

        self::assertSame(40, $this->append($id, $video, 0, QuestionnaireFiles::mp4().str_repeat('x', 100))->received);

        self::assertSame(40, filesize($this->path($id, $this->rows($id)[0])));
    }

    public function test_a_wrong_offset_answers_the_right_one_and_changes_nothing(): void
    {
        $id = $this->invitation()->id();
        $first = QuestionnaireFiles::mp4();
        $length = \strlen($first);
        $video = $this->announce($id, 'a.mp4', $length + 10)->id;
        $this->append($id, $video, 0, $first);
        $before = $this->rows($id);

        foreach ([0, $length - 1, $length + 1] as $offset) {
            self::assertSame($length, $this->append($id, $video, $offset, 'falsch')->received);
        }
        self::assertSame($before, $this->rows($id));
        self::assertStringEqualsFile($this->path($id, $before[0]), $first);

        $this->append($id, $video, $length, '0123456789');
        $complete = $this->rows($id);
        self::assertSame($length + 10, $this->append($id, $video, $length + 10, 'mehr')->received);
        self::assertSame($complete, $this->rows($id));
        self::assertStringEqualsFile($this->path($id, $complete[0]), $first.'0123456789');
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function types(): iterable
    {
        yield 'MOV' => [QuestionnaireFiles::mov(), 'mov', 'video/quicktime'];
        yield 'WebM' => [QuestionnaireFiles::webm(), 'webm', 'video/webm'];
    }

    #[DataProvider('types')]
    public function test_the_first_piece_decides_the_type(string $bytes, string $extension, string $mimeType): void
    {
        $id = $this->invitation()->id();
        $video = $this->announce($id, 'irgendwie.mp4', 1000)->id;

        $this->append($id, $video, 0, $bytes);

        $row = $this->rows($id)[0];
        self::assertSame([$video.'.'.$extension, $mimeType], [$row['stored_name'], $row['mime_type']]);
    }

    public function test_another_type_is_refused_and_changes_nothing(): void
    {
        $id = $this->invitation()->id();
        $video = $this->announce($id, 'a.mp4', 1000)->id;
        $before = $this->rows($id);

        $this->assertRefused('contributions.file.video_type', $this->piece($id, $video, 0, QuestionnaireFiles::mkv()));

        self::assertSame($before, $this->rows($id));
        self::assertDirectoryDoesNotExist(\dirname($this->path($id, $before[0])));
    }

    public function test_nothing_is_announced_or_appended_after_sending(): void
    {
        $invitation = InvitationFactory::new()->submitted()->create();
        QuestionnaireSubmissionFactory::new()->submitted()->create(['invitation' => $invitation]);
        $video = StoredFileFactory::new()->video(1000, 0)->create(['invitation' => $invitation]);

        self::assertInstanceOf(SubmissionClosed::class, $this->failure(new AnnounceVideo($invitation->id(), 'a.mp4', 1000)));
        self::assertInstanceOf(SubmissionClosed::class, $this->failure($this->piece($invitation->id(), $video->id(), 0, QuestionnaireFiles::mp4())));

        self::assertCount(1, $this->rows($invitation->id()));
    }

    public function test_only_a_video_of_the_same_invitation_takes_a_piece(): void
    {
        $invitation = $this->invitation();
        $photo = StoredFileFactory::createOne(['invitation' => $invitation, 'kind' => FileKind::Photo]);
        $foreign = StoredFileFactory::new()->video(1000, 0)->create();

        foreach ([$photo->id(), $foreign->id(), 'keine-id'] as $file) {
            self::assertInstanceOf(VideoNotFound::class, $this->failure($this->piece($invitation->id(), $file, 0, QuestionnaireFiles::mp4())));
        }
    }

    private function invitation(): Invitation
    {
        return InvitationFactory::new()->started()->create();
    }

    private function announce(string $invitationId, string $name, int $size): UploadProgress
    {
        return $this->dispatch(new AnnounceVideo($invitationId, $name, $size));
    }

    private function append(string $invitationId, string $video, int $offset, string $bytes): UploadProgress
    {
        return $this->dispatch($this->piece($invitationId, $video, $offset, $bytes));
    }

    /**
     * The type is detected as the controller does it.
     */
    private function piece(string $invitationId, string $video, int $offset, string $bytes): AppendPiece
    {
        $path = TestImages::write($this->uploads, 'piece', $bytes);

        return new AppendPiece($invitationId, $video, $offset, $path, (string) new \finfo(\FILEINFO_MIME_TYPE)->file($path));
    }

    private function assertRefused(string $messageKey, object $command): void
    {
        $failure = $this->failure($command);
        self::assertInstanceOf(UploadLimitReached::class, $failure);
        self::assertSame($messageKey, $failure->messageKey);
    }

    private function failure(object $command): ?\Throwable
    {
        try {
            $this->dispatch($command);
        } catch (HandlerFailedException $failed) {
            return $failed->getPrevious();
        }
        self::fail('The command was accepted.');
    }

    private function dispatch(object $command): UploadProgress
    {
        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);
        $progress = $bus->dispatch($command)->last(HandledStamp::class)?->getResult();
        self::assertInstanceOf(UploadProgress::class, $progress);

        return $progress;
    }

    /**
     * @return list<array{original_name: string, stored_name: string, mime_type: string, bytes_received: int, completed_at: string|null, updated_at: string}>
     */
    private function rows(string $invitationId): array
    {
        /** @var list<array{original_name: string, stored_name: string, mime_type: string, bytes_received: int, completed_at: string|null, updated_at: string}> $rows */
        $rows = $this->connection->fetchAllAssociative('SELECT original_name, stored_name, mime_type, bytes_received, completed_at, updated_at FROM contribution_files WHERE invitation_id = ? ORDER BY id', [$invitationId]);

        return $rows;
    }

    /**
     * @param array{stored_name: string, ...} $row
     */
    private function path(string $invitationId, array $row): string
    {
        $store = self::getContainer()->get(FileStore::class);
        self::assertInstanceOf(FileStore::class, $store);

        return $store->path($invitationId, $row['stored_name']);
    }
}
