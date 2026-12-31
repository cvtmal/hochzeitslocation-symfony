<?php

declare(strict_types=1);

namespace App\Contributions\CommandHandler;

use App\Contributions\Command\RemindOfVideos;
use App\Contributions\Mailer\SubmissionMailer;
use App\Contributions\ReadModel\FileDetail;
use App\Contributions\ReadModel\FileQuery;
use App\Contributions\Repository\SubmissionRepository;
use App\Contributions\ValueObject\FileKind;
use App\Contributions\ValueObject\VideoRetention;
use App\Shared\Messenger\CommandHandlerInterface;
use Psr\Clock\ClockInterface;

/**
 * A mail that failed is logged by the mailer and stays due, so the next night tries again.
 */
final class RemindOfVideosHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly SubmissionRepository $submissions,
        private readonly FileQuery $files,
        private readonly SubmissionMailer $mailer,
        private readonly ClockInterface $clock,
    ) {
    }

    public function __invoke(RemindOfVideos $command): int
    {
        $now = $this->clock->now();
        $due = $this->submissions->dueForVideoReminder(VideoRetention::deletedIfSentBefore($now), VideoRetention::remindedIfSentBefore($now));
        if ($command->dryRun) {
            return \count($due);
        }

        $sent = 0;
        foreach ($due as $submission) {
            $invitation = $submission->invitation();
            $submittedAt = $submission->submittedAt();
            \assert(null !== $submittedAt);
            $videos = array_filter($this->files->ofInvitation($invitation->id(), FileKind::Video), static fn (FileDetail $video): bool => $video->isAvailable());
            $names = array_values(array_map(static fn (FileDetail $video): string => $video->originalName, $videos));
            if ($this->mailer->sendVideoReminder($invitation->id(), $invitation->name(), $names, VideoRetention::deletionDay($submittedAt))) {
                $submission->markVideoReminderSent($now);
                ++$sent;
            }
        }

        return $sent;
    }
}
