<?php

declare(strict_types=1);

namespace App\Story;

use App\Cms\Command\SaveAuthor;
use App\Cms\Command\SaveExpertReport;
use App\Cms\Repository\AuthorRepository;
use App\Venues\Repository\VenueRepository;
use App\Venues\ValueObject\VenueStatus;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Zenstruck\Foundry\Story;

/**
 * The demo professional "DJ Beispiel" and one published Erfahrungsbericht (#22) about the published venue with the
 * lowest number. The text says "ihr/euch" on purpose, as a guest author may (`.claude/rules/i18n.md`). Idempotent:
 * returns when the author exists. Goes through the command bus, as GuideStory.
 */
final class ExpertReportStory extends Story
{
    public const string AUTHOR_SLUG = 'dj-beispiel';
    public const string REPORT_SLUG = 'heiraten-mit-dj-beispiel';

    public function __construct(
        private readonly AuthorRepository $authors,
        private readonly VenueRepository $venues,
        private readonly MessageBusInterface $commandBus,
    ) {
    }

    public function build(): void
    {
        if (null !== $this->authors->findOneBySlug(self::AUTHOR_SLUG)) {
            return;
        }
        $venue = $this->venues->findOneBy(['status' => VenueStatus::Published], ['number' => 'ASC'])
            ?? throw new \LogicException('ExpertReportStory needs a published venue: load DemoStory first.');

        $authorId = $this->commandBus->dispatch(new SaveAuthor(
            id: null,
            slug: self::AUTHOR_SLUG,
            name: 'DJ Beispiel',
            role: 'Hochzeits-DJ',
            bio: 'DJ Beispiel legt seit vielen Jahren an Hochzeiten in der ganzen Schweiz auf.',
            linkUrl: 'https://example.com/',
        ))->last(HandledStamp::class)?->getResult();
        if (!\is_string($authorId)) {
            throw new \LogicException('ExpertReportStory: SaveAuthor returned no id.');
        }

        $this->commandBus->dispatch(new SaveExpertReport(
            id: null,
            slug: self::REPORT_SLUG,
            title: null,
            metaDescription: 'Wie die Räume klingen, wo die Tanzfläche hingehört und was ihr mit der Location früh klären solltet.',
            h1: \sprintf('Heiraten in der Location %s: Tipps vom DJ', $venue->name()),
            intro: 'Ich habe hier schon oft aufgelegt. Das hat sich an euren Festen bewährt.',
            body: <<<'MD'
                ## Die Tanzfläche

                Stellt die Tische so, dass die Tanzfläche in der Mitte bleibt. So sind auch die Gäste dabei, die gerade sitzen.

                ## Technik und Lautstärke

                Fragt früh nach, bis wann ihr laut sein dürft und wo es Strom gibt.
                MD,
            quote: 'Hier bleibt die Tanzfläche bis zum letzten Lied voll.',
            videoUrl: 'https://vimeo.com/76979871',
            venueNumber: $venue->number(),
            authorId: $authorId,
            publishedOn: (new \DateTimeImmutable('today'))->format('Y-m-d'),
        ));
    }
}
