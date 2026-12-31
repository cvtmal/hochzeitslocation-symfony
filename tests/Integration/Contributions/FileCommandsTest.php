<?php

declare(strict_types=1);

namespace App\Tests\Integration\Contributions;

use App\Contributions\Command\DeleteInvitation;
use App\Contributions\Command\RemoveFile;
use App\Contributions\Command\StoreFiles;
use App\Contributions\Exception\SubmissionClosed;
use App\Contributions\Exception\UploadLimitReached;
use App\Contributions\FileStore;
use App\Contributions\ValueObject\FileKind;
use App\Contributions\ValueObject\IncomingFile;
use App\Factory\InvitationFactory;
use App\Factory\QuestionnaireSubmissionFactory;
use App\Factory\StoredFileFactory;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Tests\Support\Media\MediaFiles;
use App\Tests\Support\Media\TestImages;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Zenstruck\Foundry\Test\Factories;

/**
 * Storing and removing the files of an invitation (#102, R-92, R-98).
 */
final class FileCommandsTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use RollsBackDatabase {
        setUp as private beginTransaction;
        tearDown as private rollBackTransaction;
    }

    private string $uploads;

    protected function setUp(): void
    {
        $this->beginTransaction();
        $this->uploads = sys_get_temp_dir().'/file-commands-'.uniqid();
    }

    protected function tearDown(): void
    {
        MediaFiles::removeDirectory($this->uploads);
        $this->rollBackTransaction();
    }

    public function test_photos_are_stored_with_their_name_and_count_as_activity(): void
    {
        self::mockTime('2027-01-02 10:00:00 UTC');
        $id = InvitationFactory::new()->started()->create()->id();
        $long = str_repeat('ü', 300).'.jpg';

        $this->dispatch(new StoreFiles($id, FileKind::Photo, [$this->jpeg('Bild 1.jpg'), $this->jpeg($long)]));

        $rows = $this->rows($id);
        self::assertSame(['Bild 1.jpg', str_repeat('ü', 251).'.jpg'], array_column($rows, 'original_name'));
        self::assertSame(['photo', 'photo'], array_column($rows, 'kind'));
        self::assertSame(['image/jpeg', 'image/jpeg'], array_column($rows, 'mime_type'));
        foreach ($rows as $row) {
            self::assertSame($row['id'].'.jpg', $row['stored_name']);
            self::assertSame($row['size'], filesize($this->path($id, $row)));
        }
        self::assertSame('2027-01-02', substr((string) $this->connection->fetchOne('SELECT last_activity_at FROM contribution_invitations WHERE id = ?', [$id]), 0, 10));
        self::assertSame(0, $this->connection->fetchOne('SELECT COUNT(*) FROM admin_audit_log WHERE subject_id = ?', [$id]));
    }

    public function test_the_thirtieth_photo_is_stored_and_the_next_is_not(): void
    {
        $invitation = InvitationFactory::new()->started()->create();
        StoredFileFactory::createMany(29, ['invitation' => $invitation]);
        $id = $invitation->id();

        $this->assertRefused(UploadLimitReached::class, new StoreFiles($id, FileKind::Photo, [$this->jpeg(), $this->jpeg()]));
        self::assertCount(29, $this->rows($id));
        self::assertDirectoryDoesNotExist($this->directory($id));

        $this->dispatch(new StoreFiles($id, FileKind::Photo, [$this->jpeg()]));
        self::assertCount(30, $this->rows($id));

        $this->assertRefused(UploadLimitReached::class, new StoreFiles($id, FileKind::Photo, [$this->jpeg()]));
        $this->dispatch(new StoreFiles($id, FileKind::AuthorPhoto, [$this->jpeg()]));
        self::assertCount(31, $this->rows($id));
    }

    public function test_more_than_12_gb_in_all_is_refused(): void
    {
        $invitation = InvitationFactory::new()->started()->create();
        StoredFileFactory::createOne(['invitation' => $invitation, 'kind' => FileKind::Video, 'size' => 11_999_999_999]);

        $this->assertRefused(UploadLimitReached::class, new StoreFiles($invitation->id(), FileKind::Photo, [$this->jpeg()]));
        $this->assertRefused(UploadLimitReached::class, new StoreFiles($invitation->id(), FileKind::AuthorPhoto, [$this->jpeg()]));
        self::assertCount(1, $this->rows($invitation->id()));
    }

    public function test_a_new_author_photo_replaces_the_old_one_and_no_other_file(): void
    {
        $id = InvitationFactory::new()->started()->create()->id();
        $this->dispatch(new StoreFiles($id, FileKind::Photo, [$this->jpeg('Fest.jpg')]));
        $this->dispatch(new StoreFiles($id, FileKind::AuthorPhoto, [$this->jpeg('alt.jpg')]));
        $old = $this->row($id, 'alt.jpg');

        $this->dispatch(new StoreFiles($id, FileKind::AuthorPhoto, [$this->jpeg('neu.jpg')]));

        self::assertEqualsCanonicalizing(['Fest.jpg', 'neu.jpg'], array_column($this->rows($id), 'original_name'));
        self::assertFileDoesNotExist($this->path($id, $old));
        self::assertFileExists($this->path($id, $this->row($id, 'neu.jpg')));
        self::assertFileExists($this->path($id, $this->row($id, 'Fest.jpg')));
    }

    public function test_a_file_that_cannot_be_written_leaves_nothing_of_the_upload(): void
    {
        $id = InvitationFactory::new()->started()->create()->id();
        $missing = new IncomingFile($this->uploads.'/missing', 'weg.jpg', 'image/jpeg', 10);

        $this->assertRefused(\RuntimeException::class, new StoreFiles($id, FileKind::Photo, [$this->jpeg(), $missing]));

        self::assertSame([], $this->rows($id));
        self::assertSame([], glob($this->directory($id).'/*'));
    }

    public function test_a_removed_file_is_gone_and_a_second_tap_does_nothing(): void
    {
        $id = InvitationFactory::new()->started()->create()->id();
        $this->dispatch(new StoreFiles($id, FileKind::Photo, [$this->jpeg('a.jpg'), $this->jpeg('b.jpg')]));
        $row = $this->row($id, 'a.jpg');

        $this->dispatch(new RemoveFile($id, $row['id']));
        $this->dispatch(new RemoveFile($id, $row['id']));
        $this->dispatch(new RemoveFile($id, 'keine-id'));

        self::assertSame(['b.jpg'], array_column($this->rows($id), 'original_name'));
        self::assertFileDoesNotExist($this->path($id, $row));
        self::assertFileExists($this->path($id, $this->row($id, 'b.jpg')));
    }

    public function test_a_file_of_another_invitation_stays(): void
    {
        $id = InvitationFactory::new()->started()->create()->id();
        $other = InvitationFactory::new()->started()->create()->id();
        $this->dispatch(new StoreFiles($other, FileKind::Photo, [$this->jpeg('a.jpg')]));
        $row = $this->row($other, 'a.jpg');

        $this->dispatch(new RemoveFile($id, $row['id']));

        self::assertCount(1, $this->rows($other));
        self::assertFileExists($this->path($other, $row));
    }

    public function test_nothing_is_stored_or_removed_after_sending(): void
    {
        $invitation = InvitationFactory::new()->submitted()->create();
        QuestionnaireSubmissionFactory::new()->submitted()->create(['invitation' => $invitation]);
        $file = StoredFileFactory::createOne(['invitation' => $invitation]);

        $this->assertRefused(SubmissionClosed::class, new StoreFiles($invitation->id(), FileKind::Photo, [$this->jpeg()]));
        $this->assertRefused(SubmissionClosed::class, new RemoveFile($invitation->id(), $file->id()));

        self::assertCount(1, $this->rows($invitation->id()));
        self::assertDirectoryDoesNotExist($this->directory($invitation->id()));
    }

    public function test_deleting_the_invitation_deletes_rows_and_directory(): void
    {
        $id = InvitationFactory::new()->started()->create()->id();
        $this->dispatch(new StoreFiles($id, FileKind::Photo, [$this->jpeg(), $this->jpeg()]));
        self::assertDirectoryExists($this->directory($id));

        $this->dispatch(new DeleteInvitation($id));

        self::assertSame([], $this->rows($id));
        self::assertDirectoryDoesNotExist($this->directory($id));
    }

    private function jpeg(string $name = 'Foto.jpg'): IncomingFile
    {
        $bytes = TestImages::jpeg(64, 48);

        return new IncomingFile(TestImages::write($this->uploads, uniqid('', true), $bytes), $name, 'image/jpeg', \strlen($bytes));
    }

    /**
     * @param class-string<\Throwable> $exception
     */
    private function assertRefused(string $exception, object $command): void
    {
        try {
            $this->dispatch($command);
            self::fail('The command was accepted.');
        } catch (HandlerFailedException $failed) {
            self::assertInstanceOf($exception, $failed->getPrevious());
        }
    }

    private function dispatch(object $command): void
    {
        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);
        $bus->dispatch($command);
    }

    /**
     * @return list<array{id: string, kind: string, original_name: string, stored_name: string, size: int, mime_type: string}>
     */
    private function rows(string $invitationId): array
    {
        /** @var list<array{id: string, kind: string, original_name: string, stored_name: string, size: int, mime_type: string}> $rows */
        $rows = $this->connection->fetchAllAssociative('SELECT id, kind, original_name, stored_name, size, mime_type FROM contribution_files WHERE invitation_id = ? ORDER BY created_at, id', [$invitationId]);

        return $rows;
    }

    /**
     * @return array{id: string, kind: string, original_name: string, stored_name: string, size: int, mime_type: string}
     */
    private function row(string $invitationId, string $name): array
    {
        foreach ($this->rows($invitationId) as $row) {
            if ($name === $row['original_name']) {
                return $row;
            }
        }
        self::fail(\sprintf('No file "%s".', $name));
    }

    /**
     * @param array{stored_name: string, ...} $row
     */
    private function path(string $invitationId, array $row): string
    {
        return $this->store()->path($invitationId, $row['stored_name']);
    }

    private function directory(string $invitationId): string
    {
        return \dirname($this->store()->path($invitationId, 'x'));
    }

    private function store(): FileStore
    {
        $store = self::getContainer()->get(FileStore::class);
        self::assertInstanceOf(FileStore::class, $store);

        return $store;
    }
}
