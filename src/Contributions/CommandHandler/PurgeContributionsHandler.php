<?php

declare(strict_types=1);

namespace App\Contributions\CommandHandler;

use App\Contributions\Command\PurgeContributions;
use App\Contributions\Command\RemoveStoredFiles;
use App\Contributions\Repository\InvitationRepository;
use App\Contributions\Repository\StoredFileRepository;
use App\Contributions\ValueObject\PurgedContributions;
use App\Shared\Messenger\CommandHandlerInterface;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DispatchAfterCurrentBusStamp;

/**
 * Answers and photos of a sent questionnaire stay until staff delete the invitation. The bytes go after the commit,
 * so a rollback loses none.
 */
final class PurgeContributionsHandler implements CommandHandlerInterface
{
    /** After the link of an invitation that was never sent expired. */
    private const int UNSENT_DAYS = 30;

    /** After the questionnaire was sent. */
    private const int VIDEO_DAYS = 90;

    /** After the last piece of an unfinished upload. */
    private const int UPLOAD_DAYS = 7;

    public function __construct(
        private readonly InvitationRepository $invitations,
        private readonly StoredFileRepository $files,
        private readonly EntityManagerInterface $em,
        private readonly MessageBusInterface $commandBus,
        private readonly ClockInterface $clock,
    ) {
    }

    public function __invoke(PurgeContributions $command): PurgedContributions
    {
        $now = $this->clock->now();
        $uploads = $this->files->unfinishedSince(self::daysBefore($now, self::UPLOAD_DAYS));
        $videos = $this->files->videosSentBefore(self::daysBefore($now, self::VIDEO_DAYS));
        $invitations = $this->invitations->unsentExpiredBefore(self::daysBefore($now, self::UNSENT_DAYS));
        $purged = new PurgedContributions(\count($invitations), \count($videos), \count($uploads));
        if ($command->dryRun) {
            return $purged;
        }

        foreach ($uploads as $upload) {
            $this->files->remove($upload);
            $this->removeBytes($upload->invitation()->id(), $upload->storedName());
        }
        foreach ($videos as $video) {
            $video->markDeleted($now);
            $this->removeBytes($video->invitation()->id(), $video->storedName());
        }
        foreach ($invitations as $invitation) {
            $this->em->remove($invitation);
            $this->removeBytes($invitation->id());
        }

        return $purged;
    }

    private function removeBytes(string $invitationId, ?string $storedName = null): void
    {
        $this->commandBus->dispatch(new RemoveStoredFiles($invitationId, $storedName), [new DispatchAfterCurrentBusStamp()]);
    }

    private static function daysBefore(\DateTimeImmutable $now, int $days): \DateTimeImmutable
    {
        return $now->modify(\sprintf('-%d days', $days));
    }
}
