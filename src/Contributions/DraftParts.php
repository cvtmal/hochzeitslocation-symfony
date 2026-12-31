<?php

declare(strict_types=1);

namespace App\Contributions;

use App\Cms\Command\SaveAuthor;
use App\Cms\Command\SaveExpertReport;
use App\Cms\Command\SaveGuide;
use App\Cms\Exception\InvalidAuthor;
use App\Cms\Exception\InvalidExpertReport;
use App\Cms\Exception\InvalidGuide;
use App\Cms\Repository\AuthorRepository;
use App\Contributions\Exception\TakeOverRefused;
use App\Contributions\ReadModel\FileDetail;
use App\Contributions\ReadModel\FileQuery;
use App\Contributions\ValueObject\FileKind;
use App\Contributions\ValueObject\Profession;
use App\Venues\SlugAllocator;
use App\Venues\ValueObject\InstagramProfile;
use App\Venues\ValueObject\VideoLink;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * What the take-overs of both questionnaires share (#106, #108): the author, and how an answer becomes a value of a
 * draft. The commands of `Cms` run inside the caller's transaction. What does not fit an author's website, Instagram
 * or photo is left out and stays readable at the invitation.
 */
final class DraftParts
{
    /** Leaves room for `-2`, `-3` … in the 64 characters of a slug. */
    private const int MAX_SLUG_BASE = 60;
    private const int MAX_WEBSITE = 255;

    public function __construct(
        private readonly AuthorRepository $authors,
        private readonly FileQuery $files,
        private readonly FileStore $store,
        private readonly TranslatorInterface $translator,
        private readonly MessageBusInterface $commandBus,
    ) {
    }

    /**
     * The chosen author as it is, or a new one from the answers.
     *
     * @param array<string, mixed> $answers
     *
     * @return array{id: string, photoLeftOut: bool} the last: an uploaded photo could not be processed
     *
     * @throws TakeOverRefused
     */
    public function author(string $invitationId, ?string $authorId, array $answers): array
    {
        if (null !== $authorId) {
            return ['id' => $authorId, 'photoLeftOut' => false];
        }

        $photo = array_find($this->files->ofInvitation($invitationId, FileKind::AuthorPhoto), static fn (FileDetail $file): bool => $file->isAvailable());
        $usablePhoto = true === $photo?->hasPreview ? $photo : null;

        return [
            'id' => $this->createAuthor($invitationId, $answers, $usablePhoto),
            'photoLeftOut' => null !== $photo && null === $usablePhoto,
        ];
    }

    /**
     * @return string the id of what the command stored
     *
     * @throws TakeOverRefused
     */
    public function dispatch(string $invitationId, SaveAuthor|SaveExpertReport|SaveGuide $command): string
    {
        try {
            $id = $this->commandBus->dispatch($command)->last(HandledStamp::class)?->getResult();
        } catch (HandlerFailedException $failure) {
            $cause = $failure->getPrevious();
            throw $cause instanceof InvalidAuthor || $cause instanceof InvalidExpertReport || $cause instanceof InvalidGuide ? TakeOverRefused::invalid($invitationId, $cause) : $failure;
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
            default => $this->translator->trans('profession.'.$profession->value, [], 'contributions'),
        };
    }

    /**
     * @param array<string, mixed> $answers
     */
    public static function text(array $answers, string $code): string
    {
        $answer = $answers[$code] ?? null;

        return \is_string($answer) ? trim($answer) : '';
    }

    /**
     * Looked up before the dispatch, because a violated unique index closes the EntityManager.
     *
     * @param \Closure(string): bool $isTaken
     */
    public static function freeSlug(string $name, string $fallback, \Closure $isTaken): string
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

    public static function firstVideo(mixed $links): ?string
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
}
