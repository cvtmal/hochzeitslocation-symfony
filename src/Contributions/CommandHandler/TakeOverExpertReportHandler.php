<?php

declare(strict_types=1);

namespace App\Contributions\CommandHandler;

use App\Cms\Command\SaveExpertReport;
use App\Cms\Repository\ExpertReportRepository;
use App\Contributions\Command\TakeOverExpertReport;
use App\Contributions\DraftParts;
use App\Contributions\Exception\TakeOverRefused;
use App\Contributions\Questionnaire\AnswersAsMarkdown;
use App\Contributions\Questionnaire\ExpertReportQuestionnaire;
use App\Contributions\Repository\InvitationRepository;
use App\Contributions\Repository\SubmissionRepository;
use App\Contributions\ValueObject\InvitationKind;
use App\Shared\Messenger\CommandHandlerInterface;
use App\Venues\Entity\Venue;
use App\Venues\Repository\VenueRepository;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Makes the draft with the commands of `Cms`, inside this handler's transaction: when one of them refuses, neither
 * an author nor a report is left. Nothing is published.
 */
final class TakeOverExpertReportHandler implements CommandHandlerInterface
{
    private const int MAX_H1 = 120;

    public function __construct(
        private readonly InvitationRepository $invitations,
        private readonly SubmissionRepository $submissions,
        private readonly VenueRepository $venues,
        private readonly ExpertReportRepository $reports,
        private readonly ExpertReportQuestionnaire $questionnaire,
        private readonly AnswersAsMarkdown $markdown,
        private readonly DraftParts $parts,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /**
     * @return bool whether an uploaded author photo was left out because it could not be processed
     *
     * @throws TakeOverRefused
     */
    public function __invoke(TakeOverExpertReport $command): bool
    {
        $id = $command->invitationId;
        $invitation = $this->invitations->lock($id);
        $submission = $this->submissions->ofLockedInvitation($id);
        if (InvitationKind::ExpertReport !== $invitation->kind() || null === $submission?->submittedAt()) {
            throw TakeOverRefused::notSubmitted($id);
        }
        if (null !== $submission->expertReport()) {
            throw TakeOverRefused::alreadyTakenOver($id);
        }

        $answers = $submission->answers();
        $location = $answers['location'] ?? null;
        $venue = $this->venue(\is_array($location) ? $location['venue'] ?? null : null)
            ?? $this->venue($command->venueId)
            ?? throw TakeOverRefused::venueMissing($id);

        $author = $this->parts->author($id, $command->authorId, $answers);
        $reportId = $this->createReport($id, $answers, $venue, $author['id']);

        $submission->takeOver($this->reports->find($reportId) ?? throw new \LogicException('The new report is missing.'));

        return $author['photoLeftOut'];
    }

    private function venue(mixed $id): ?Venue
    {
        return \is_string($id) && Uuid::isValid($id) ? $this->venues->find($id) : null;
    }

    /**
     * @param array<string, mixed> $answers
     */
    private function createReport(string $invitationId, array $answers, Venue $venue, string $authorId): string
    {
        // Steps 2 to 5 hold the text; the first is about the person, the last two hold files and ticks.
        $body = $this->markdown->of(\array_slice($this->questionnaire->steps($answers), 1, 4), $answers);

        return $this->parts->dispatch($invitationId, new SaveExpertReport(
            id: null,
            slug: DraftParts::freeSlug($venue->name(), 'erfahrungsbericht', fn (string $slug): bool => null !== $this->reports->findOneBySlug($slug)),
            title: null,
            metaDescription: null,
            h1: mb_substr($this->translator->trans('take_over.h1', ['venue' => $venue->name(), 'name' => DraftParts::text($answers, 'full_name')], 'contributions'), 0, self::MAX_H1),
            intro: null,
            body: '' === $body ? $this->translator->trans('take_over.empty_body', [], 'contributions') : $body,
            quote: null,
            videoUrl: DraftParts::firstVideo($answers['links'] ?? null),
            venueNumber: $venue->number(),
            authorId: $authorId,
            publishedOn: null,
        ));
    }
}
