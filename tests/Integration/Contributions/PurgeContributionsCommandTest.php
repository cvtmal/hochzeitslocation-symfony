<?php

declare(strict_types=1);

namespace App\Tests\Integration\Contributions;

use App\Contributions\Entity\Invitation;
use App\Contributions\Entity\StoredFile;
use App\Contributions\FileStore;
use App\Contributions\ValueObject\FileKind;
use App\Contributions\ValueObject\VideoRetention;
use App\Factory\InvitationFactory;
use App\Factory\QuestionnaireSubmissionFactory;
use App\Factory\StoredFileFactory;
use App\Tests\Support\Admin\RollsBackDatabase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Mailer\Event\MessageEvent;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mime\Email;
use Zenstruck\Foundry\Test\Factories;

/**
 * The three retention rules of the questionnaires (#107, R-97), and the reminder before videos go. An invitation and an
 * unfinished upload stay on their boundary; videos go by calendar day.
 */
final class PurgeContributionsCommandTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use RollsBackDatabase {
        tearDown as private rollBackTransaction;
    }

    private const string NOW = '2027-06-01 03:15:00 UTC';

    /** @var list<string> */
    private array $invitationIds = [];

    protected function tearDown(): void
    {
        foreach ($this->invitationIds as $id) {
            $this->store()->removeAll($id);
        }
        $this->rollBackTransaction();
    }

    public function test_an_unsent_invitation_goes_30_days_after_its_link_expired(): void
    {
        $days = Invitation::VALID_DAYS + 30;
        $this->at($days, 1);
        $gone = $this->invitation(InvitationFactory::new()->started());
        QuestionnaireSubmissionFactory::new()->answers(['text' => 'Schön'], 2)->create(['invitation' => $gone]);
        $photo = $this->file($gone);
        $locked = $this->invitation(InvitationFactory::new()->locked());
        $extended = $this->invitation(InvitationFactory::new()->opened());
        $sent = $this->invitation(InvitationFactory::new()->submitted());
        QuestionnaireSubmissionFactory::new()->answers(['text' => 'Gut'], 7)->submitted()->create(['invitation' => $sent]);
        $sentPhoto = $this->file($sent);
        $this->at($days);
        $boundary = $this->invitation(InvitationFactory::new()->started());
        $boundaryPhoto = $this->file($boundary);
        $this->at(31);
        $extended->extend(new \DateTimeImmutable(self::NOW)->modify('-31 days'));
        $this->em->flush();

        self::assertSame('2 invitations, 0 videos and 0 unfinished uploads deleted.', $this->purge());

        self::assertSame(self::sorted($boundary->id(), $extended->id(), $sent->id()), $this->ids('SELECT id FROM contribution_invitations'));
        self::assertSame([$sent->id()], $this->ids('SELECT invitation_id FROM contribution_submissions'));
        self::assertStringContainsString('Gut', $this->answers($sent));
        self::assertSame(self::sorted($sentPhoto->id(), $boundaryPhoto->id()), $this->ids('SELECT id FROM contribution_files'));
        self::assertDirectoryDoesNotExist(\dirname($this->path($photo)));
        self::assertFileExists($this->path($sentPhoto));
        self::assertFileExists($this->path($boundaryPhoto));
        self::assertNotContains($locked->id(), $this->ids('SELECT id FROM contribution_invitations'));
    }

    public function test_the_videos_of_a_sent_questionnaire_go_on_day_90(): void
    {
        $this->at(90);
        $old = $this->sent();
        $video = $this->file($old, 'video');
        $photo = $this->file($old);
        $authorPhoto = $this->file($old, 'author_photo');
        $this->at(89);
        $boundary = $this->file($this->sent(), 'video');
        $this->at(59);
        $unsent = $this->file($this->invitation(InvitationFactory::new()->started()), 'video');

        self::assertSame('0 invitations, 1 videos and 0 unfinished uploads deleted.', $this->purge());

        self::assertFileDoesNotExist($this->path($video));
        self::assertSame(self::NOW, $this->deletedAt($video));
        foreach ([$photo, $authorPhoto, $boundary, $unsent] as $kept) {
            self::assertFileExists($this->path($kept));
            self::assertNull($this->deletedAt($kept));
        }
        self::assertStringContainsString('Gut', $this->answers($old));

        self::assertSame('0 invitations, 0 videos and 0 unfinished uploads deleted.', $this->purge());
        self::assertSame(self::NOW, $this->deletedAt($video));
    }

    /**
     * The nightly job runs at 03:15 in Zurich: who sent in the evening is still told the day on which it happens.
     */
    public function test_the_videos_go_on_the_day_that_staff_are_told(): void
    {
        self::mockTime('2027-03-03 23:30:00 Europe/Zurich');
        $video = $this->file($this->sent(), 'video');
        self::assertSame('2027-06-01', VideoRetention::deletionDay(new \DateTimeImmutable('2027-03-03 23:30:00 Europe/Zurich'))->format('Y-m-d'));

        self::assertSame('0 invitations, 0 videos and 0 unfinished uploads deleted.', $this->purge(now: '2027-05-31 03:15:00 Europe/Zurich'));
        self::assertNull($this->deletedAt($video));
        self::assertSame('0 invitations, 1 videos and 0 unfinished uploads deleted.', $this->purge(now: '2027-06-01 03:15:00 Europe/Zurich'));
        self::assertNotNull($this->deletedAt($video));
    }

    public function test_staff_are_reminded_once_from_day_76_on(): void
    {
        $this->at(75);
        $this->file($this->sent(), 'video');
        $this->at(76);
        $invitation = $this->sent('Anna Muster');
        $this->file($invitation, 'video', name: 'Trauung.mp4');
        $this->file($invitation, 'video', name: 'Fest <1>.mp4');
        $this->file($invitation, 'video', 3, 'Halb.mp4');
        $this->file($invitation, 'video', name: 'Weg.mp4', deleted: true);
        $this->file($invitation);

        self::assertSame('1 reminders sent.', $this->remind());
        self::assertSame('0 reminders sent.', $this->remind());

        self::assertEmailCount(1);
        $mail = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $mail);
        self::assertSame('hallo@hochzeitslocation.ch', $mail->getTo()[0]->getAddress());
        self::assertSame('Videos werden bald gelöscht: Anna Muster', $mail->getSubject());
        $html = (string) $mail->getHtmlBody();
        self::assertStringContainsString('von Anna Muster werden am 15.06.2027 gelöscht', $html);
        self::assertStringContainsString('Trauung.mp4', $html);
        self::assertStringContainsString('Fest &lt;1&gt;.mp4', $html);
        self::assertStringNotContainsString('Halb.mp4', $html);
        self::assertStringNotContainsString('Weg.mp4', $html);
        self::assertStringNotContainsString('Foto.jpg', $html);
        self::assertMatchesRegularExpression('~href="https?://[^"/]+/admin/einladungen/'.$invitation->id().'"~', $html);
    }

    public function test_after_missed_nights_the_reminder_still_goes_until_the_day_before(): void
    {
        $this->at(90);
        $this->file($this->sent('Zu spät'), 'video');
        $this->at(89);
        $this->file($this->sent('Morgen'), 'video');

        self::assertSame('1 reminders would be sent.', $this->remind(['--dry-run' => true]));
        self::assertEmailCount(0);
        self::assertSame('1 reminders sent.', $this->remind());

        self::assertEmailCount(1);
        self::assertSame('Videos werden bald gelöscht: Morgen', self::getMailerMessage() instanceof Email ? self::getMailerMessage()->getSubject() : null);
    }

    public function test_without_a_video_left_nobody_is_reminded(): void
    {
        $this->at(80);
        $invitation = $this->sent();
        $this->file($invitation);
        $this->file($invitation, 'video', 3);
        $this->file($invitation, 'video', deleted: true);
        $this->file($this->invitation(InvitationFactory::new()->started()), 'video');

        self::assertSame('0 reminders sent.', $this->remind());
        self::assertEmailCount(0);
    }

    public function test_a_failed_reminder_is_tried_again_the_next_night(): void
    {
        $this->at(76);
        $this->file($this->sent(), 'video');
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $down = static fn (): never => throw new TransportException('The mail server is down.');
        $dispatcher->addListener(MessageEvent::class, $down);

        self::assertSame('0 reminders sent.', $this->remind());
        $dispatcher->removeListener(MessageEvent::class, $down);

        self::assertSame('1 reminders sent.', $this->remind(now: '2027-06-02 03:15:00 UTC'));
        self::assertSame('0 reminders sent.', $this->remind(now: '2027-06-03 03:15:00 UTC'));
    }

    public function test_an_upload_unfinished_for_7_days_goes(): void
    {
        $this->at(7, 1);
        $begun = $this->invitation(InvitationFactory::new()->started());
        $sent = $this->sent();
        $gone = [$this->file($begun, 'video', 0), $this->file($begun, 'video', 3), $this->file($sent, 'video', 3)];
        $complete = $this->file($begun, 'video');
        $activity = $this->lastActivity($begun);
        $this->at(7);
        $boundary = $this->file($begun, 'video', 3);

        self::assertSame('0 invitations, 0 videos and 3 unfinished uploads deleted.', $this->purge());

        self::assertSame(self::sorted($complete->id(), $boundary->id()), $this->ids('SELECT id FROM contribution_files'));
        foreach ($gone as $file) {
            self::assertFileDoesNotExist($this->path($file));
        }
        self::assertFileExists($this->path($complete));
        self::assertFileExists($this->path($boundary));
        self::assertSame($activity, $this->lastActivity($begun));
    }

    public function test_dry_run_deletes_nothing(): void
    {
        $this->at(91);
        $unsent = $this->invitation(InvitationFactory::new()->started());
        $sent = $this->sent();
        $files = [$this->file($unsent), $this->file($sent, 'video'), $this->file($sent, 'video', 3)];

        self::assertSame('1 invitations, 1 videos and 1 unfinished uploads would be deleted.', $this->purge(['--dry-run' => true]));

        self::assertSame(self::sorted($unsent->id(), $sent->id()), $this->ids('SELECT id FROM contribution_invitations'));
        self::assertCount(3, $this->ids('SELECT id FROM contribution_files'));
        foreach ($files as $file) {
            self::assertFileExists($this->path($file));
            self::assertNull($this->deletedAt($file));
        }

        self::assertSame('1 invitations, 1 videos and 1 unfinished uploads deleted.', $this->purge());
    }

    /**
     * What is created next is that old.
     */
    private function at(int $daysAgo, int $secondsMore = 0): void
    {
        self::mockTime(new \DateTimeImmutable(self::NOW)->modify(\sprintf('-%d days -%d seconds', $daysAgo, $secondsMore)));
    }

    private function invitation(InvitationFactory $factory): Invitation
    {
        $invitation = $factory->create();
        $this->invitationIds[] = $invitation->id();

        return $invitation;
    }

    private function sent(string $name = 'Dario Beispiel'): Invitation
    {
        $invitation = $this->invitation(InvitationFactory::new()->submitted()->with(['name' => $name]));
        QuestionnaireSubmissionFactory::new()->answers(['text' => 'Gut'], 7)->submitted()->create(['invitation' => $invitation]);

        return $invitation;
    }

    /**
     * A row with bytes on disk.
     *
     * @param int $received of a video of 5 bytes
     */
    private function file(Invitation $invitation, string $kind = 'photo', int $received = 5, string $name = 'Film.mp4', bool $deleted = false): StoredFile
    {
        $file = 'video' === $kind
            ? StoredFileFactory::new()->video(5, $received)->create(['invitation' => $invitation, 'originalName' => $name])
            : StoredFileFactory::createOne(['invitation' => $invitation, 'kind' => FileKind::from($kind)]);
        if ($deleted) {
            $file->markDeleted(Clock::get()->now());
            $this->em->flush();
        }
        $path = $this->path($file);
        if (!is_dir(\dirname($path))) {
            mkdir(\dirname($path), 0o775, true);
        }
        file_put_contents($path, 'bytes');

        return $file;
    }

    /**
     * @param array<string, mixed> $input
     */
    private function purge(array $input = [], string $now = self::NOW): string
    {
        return $this->nightly($input, $now)[0];
    }

    /**
     * @param array<string, mixed> $input
     */
    private function remind(array $input = [], string $now = self::NOW): string
    {
        return $this->nightly($input, $now)[1];
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return list<string> the lines: what was deleted, how many reminders went out
     */
    private function nightly(array $input, string $now): array
    {
        self::mockTime($now);
        $this->em->clear();
        \assert(null !== self::$kernel);
        $tester = new CommandTester(new Application(self::$kernel)->find('app:contributions:purge'));
        $tester->execute($input);
        self::assertSame(0, $tester->getStatusCode());
        $this->em->clear();

        return explode("\n", trim($tester->getDisplay()));
    }

    private function store(): FileStore
    {
        $store = self::getContainer()->get(FileStore::class);
        self::assertInstanceOf(FileStore::class, $store);

        return $store;
    }

    private function path(StoredFile $file): string
    {
        return $this->store()->path($file->invitation()->id(), $file->storedName());
    }

    private function deletedAt(StoredFile $file): ?string
    {
        $value = $this->connection->fetchOne('SELECT deleted_at FROM contribution_files WHERE id = ?', [$file->id()]);
        self::assertNotFalse($value, 'The row is gone.');

        return null === $value ? null : new \DateTimeImmutable((string) $value)->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s').' UTC';
    }

    private function answers(Invitation $invitation): string
    {
        return (string) $this->connection->fetchOne('SELECT answers FROM contribution_submissions WHERE invitation_id = ?', [$invitation->id()]);
    }

    private function lastActivity(Invitation $invitation): string
    {
        return (string) $this->connection->fetchOne('SELECT last_activity_at FROM contribution_invitations WHERE id = ?', [$invitation->id()]);
    }

    /**
     * @return list<string>
     */
    private function ids(string $sql): array
    {
        /** @var list<string> $ids */
        $ids = $this->connection->fetchFirstColumn($sql);

        return self::sorted(...$ids);
    }

    /**
     * @return list<string>
     */
    private static function sorted(string ...$ids): array
    {
        sort($ids);

        return $ids;
    }
}
