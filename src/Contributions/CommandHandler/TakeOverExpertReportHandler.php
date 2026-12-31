<?php

declare(strict_types=1);

namespace App\Contributions\CommandHandler;

use App\Cms\Command\SaveAuthor;
use App\Cms\Command\SaveExpertReport;
use App\Cms\Exception\InvalidAuthor;
use App\Cms\Exception\InvalidExpertReport;
use App\Cms\Repository\AuthorRepository;
use App\Cms\Repository\ExpertReportRepository;
use App\Contributions\Command\TakeOverExpertReport;
use App\Contributions\Exception\TakeOverRefused;
use App\Contributions\FileStore;
use App\Contributions\Questionnaire\AnswersAsMarkdown;
use App\Contributions\Questionnaire\ExpertReportQuestionnaire;
use App\Contributions\ReadModel\FileDetail;
use App\Contributions\ReadModel\FileQuery;
use App\Contributions\Repository\InvitationRepository;
use App\Contributions\Repository\SubmissionRepository;
use App\Contributions\ValueObject\FileKind;
use App\Contributions\ValueObject\InvitationKind;
use App\Contributions\ValueObject\Profession;
use App\Shared\Messenger\CommandHandlerInterface;
use App\Venues\Entity\Venue;
use App\Venues\Repository\VenueRepository;
use App\Venues\SlugAllocator;
use App\Venues\ValueObject\InstagramProfile;
use App\Venues\ValueObject\VideoLink;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Makes the draft with the commands of `Cms`, inside this handler's transaction: when one of them refuses, neither
 * an author nor a report is left. Nothing is published. What does not fit an author's website, Instagram or photo is
 * left out and stays readable at the invitation.
 */
final class TakeOverExpertReportHandler implements CommandHandlerInterface
{
    /** Leaves room for `-2`, `-3` … in the 64 characters of a slug. */
    private const int MAX_SLUG_BASE = 60;
    private const int MAX_H1 = 120;
    private const int MAX_WEBSITE = 255;

    public function __construct(
        private readonly InvitationRepository $invitations,
        private readonly SubmissionRepository $submissions,
        private readonly VenueRepository $venues,
        private readonly AuthorRepository $authors,
        private readonly ExpertReportRepository $reports,
        private readonly ExpertReportQuestionnaire $questionnaire,
        private readonly AnswersAsMarkdown $markdown,
        private readonly FileQuery $files,
        private readonly FileStore $store,
        private readonly TranslatorInterface $translator,
        private readonly MessageBusInterface $commandBus,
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

        $photo = null === $command->authorId ? $this->files->ofInvitation($id, FileKind::AuthorPhoto)[0] ?? null : null;
        $usablePhoto = true === $photo?->hasPreview ? $photo : null;
        $authorId = $command->authorId ?? $this->createAuthor($id, $answers, $usablePhoto);
        $reportId = $this->createReport($id, $answers, $venue, $authorId);

        $submission->takeOver($this->reports->find($reportId) ?? throw new \LogicException('The new report is missing.'));

        return null !== $photo && null === $usablePhoto;
    }

    private function venue(mixed $id): ?Venue
    {
        return \is_string($id) && Uuid::isValid($id) ? $this->venues->find($id) : null;
    }

    /**
     * @param array<string, mixed> $answers
     */
    private function createAuthor(string $invitationId, array $answers, ?FileDetail $photo): string
    {
        $name = self::text($answers, 'full_name');

        return $this->dispatch($invitationId, new SaveAuthor(
            null,
            self::freeSlug($name, 'autor', fn (string $slug): bool => null !== $this->authors->findOneBySlug($slug)),
            $name,
            $this->role($answers),
            self::text($answers, 'portrait'),
            self::website(self::text($answers, 'website')),
            // A file with a preview went through the same pipeline once, so it does not run out of memory here.
            null === $photo ? null : $this->store->path($photo->invitationId, $photo->storedName),
            $photo?->mimeType,
            instagram: InstagramProfile::fromInput(self::text($answers, 'instagram'))?->url(),
        ));
    }

    /**
     * @param array<string, mixed> $answers
     */
    private function createReport(string $invitationId, array $answers, Venue $venue, string $authorId): string
    {
        // Steps 2 to 5 hold the text; the first is about the person, the last two hold files and ticks.
        $body = $this->markdown->of(\array_slice($this->questionnaire->steps($answers), 1, 4), $answers);

        return $this->dispatch($invitationId, new SaveExpertReport(
            id: null,
            slug: self::freeSlug($venue->name(), 'erfahrungsbericht', fn (string $slug): bool => null !== $this->reports->findOneBySlug($slug)),
            title: null,
            metaDescription: null,
            h1: mb_substr($this->trans('take_over.h1', ['venue' => $venue->name(), 'name' => self::text($answers, 'full_name')]), 0, self::MAX_H1),
            intro: null,
            body: '' === $body ? $this->trans('take_over.empty_body') : $body,
            quote: null,
            videoUrl: self::firstVideo($answers['links'] ?? null),
            venueNumber: $venue->number(),
            authorId: $authorId,
            publishedOn: null,
        ));
    }

    /**
     * @return string the id of what the command stored
     */
    private function dispatch(string $invitationId, SaveAuthor|SaveExpertReport $command): string
    {
        try {
            $id = $this->commandBus->dispatch($command)->last(HandledStamp::class)?->getResult();
        } catch (HandlerFailedException $failure) {
            $cause = $failure->getPrevious();
            throw $cause instanceof InvalidAuthor || $cause instanceof InvalidExpertReport ? TakeOverRefused::invalid($invitationId, $cause) : $failure;
        }

        return \is_string($id) ? $id : throw new \LogicException('The command answered no id.');
    }

    /**
     * @param array<string, mixed> $answers
     */
    private function role(array $answers): ?string
    {
        $profession = Profession::tryFrom(self::text($answers, 'profession'));

        return match ($profession) {
            null => null,
            Profession::Other => self::text($answers, 'profession_other'),
            default => $this->trans('profession.'.$profession->value),
        };
    }

    /**
     * @param array<string, string> $parameters
     */
    private function trans(string $key, array $parameters = []): string
    {
        return $this->translator->trans($key, $parameters, 'contributions');
    }

    /**
     * @param array<string, mixed> $answers
     */
    private static function text(array $answers, string $code): string
    {
        $answer = $answers[$code] ?? null;

        return \is_string($answer) ? trim($answer) : '';
    }

    /**
     * Looked up before the dispatch, because a violated unique index closes the EntityManager.
     *
     * @param \Closure(string): bool $isTaken
     */
    private static function freeSlug(string $name, string $fallback, \Closure $isTaken): string
    {
        $base = SlugAllocator::base($name);
        if (\strlen($base) > self::MAX_SLUG_BASE) {
            $hyphen = strrpos(substr($base, 0, self::MAX_SLUG_BASE + 1), '-');
            $base = substr($base, 0, false === $hyphen ? self::MAX_SLUG_BASE : $hyphen);
        }
        $base = '' === $base ? $fallback : $base;

        $slug = $base;
        for ($number = 2; $isTaken($slug); ++$number) {
            $slug = $base.'-'.$number;
        }

        return $slug;
    }

    /**
     * The person types «www.example.ch» or anything else; what is no web address is left out.
     */
    private static function website(string $answer): ?string
    {
        if ('' === $answer || 1 === preg_match('/\s/u', $answer)) {
            return null;
        }
        $url = self::withScheme($answer);
        $parts = parse_url($url);
        if (
            false === $parts
            || !\in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            || 1 !== preg_match('/[^.]\.[^.]/', $parts['host'] ?? '')
            || isset($parts['user'])
            || mb_strlen($url) > self::MAX_WEBSITE
        ) {
            return null;
        }

        return $url;
    }

    private static function firstVideo(mixed $links): ?string
    {
        foreach (\is_array($links) ? $links : [] as $link) {
            if (!\is_string($link) || '' === trim($link)) {
                continue;
            }
            try {
                return VideoLink::fromInput(self::withScheme(trim($link)))?->url();
            } catch (\InvalidArgumentException) {
                // Another link may be the video.
            }
        }

        return null;
    }

    private static function withScheme(string $address): string
    {
        return 1 === preg_match('~^[a-z][a-z0-9+.-]*://~i', $address) ? $address : 'https://'.$address;
    }
}
