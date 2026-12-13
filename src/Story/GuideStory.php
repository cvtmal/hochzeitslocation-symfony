<?php

declare(strict_types=1);

namespace App\Story;

use App\Cms\Command\SaveAuthor;
use App\Cms\Command\SaveGuide;
use App\Cms\Repository\AuthorRepository;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Zenstruck\Foundry\Story;

/**
 * The demo author "Toni" and one published guide with a venue list of "Freie Trauung möglich" (#80).
 * Idempotent: returns when the author exists. Goes through the command bus, so the audit log records
 * a Console actor and the handlers' rules apply.
 */
final class GuideStory extends Story
{
    public const string AUTHOR_SLUG = 'toni';
    public const string GUIDE_SLUG = 'freie-trauung';

    public function __construct(
        private readonly AuthorRepository $authors,
        private readonly MessageBusInterface $commandBus,
    ) {
    }

    public function build(): void
    {
        if (null !== $this->authors->findOneBySlug(self::AUTHOR_SLUG)) {
            return;
        }

        $authorId = $this->commandBus->dispatch(new SaveAuthor(
            id: null,
            slug: self::AUTHOR_SLUG,
            name: 'Toni',
            role: 'Redaktion',
            bio: 'Toni kennt die Hochzeitslocations der Schweiz und hilft dir, die passende für euren Tag zu finden.',
            linkUrl: null,
        ))->last(HandledStamp::class)?->getResult();
        if (!\is_string($authorId)) {
            throw new \LogicException('GuideStory: SaveAuthor returned no id.');
        }

        $this->commandBus->dispatch(new SaveGuide(
            id: null,
            slug: self::GUIDE_SLUG,
            title: 'Freie Trauung: die passende Location finden',
            metaDescription: 'Worauf du bei einer Location für eure freie Trauung achten solltest, und Locations, in denen sie möglich ist.',
            h1: 'Freie Trauung: so findest du die passende Location',
            intro: 'Eine freie Trauung gestaltet ihr ganz nach euren Vorstellungen. Hier erfährst du, worauf es bei der Location ankommt.',
            body: <<<'MD'
                ## Was ist eine freie Trauung?

                Bei einer freien Trauung führt eine Traurednerin oder ein Trauredner durch die Zeremonie. Ort, Ablauf und Worte bestimmt ihr selbst.

                ## Worauf du bei der Location achten solltest

                ### Platz im Freien und ein Plan B

                Ein Garten oder eine Terrasse ist schön, doch frag nach einem gedeckten Ort für den Fall, dass es regnet.

                ### Technik und Bestuhlung

                Kläre, ob Stühle, Mikrofon und Lautsprecher vor Ort sind oder ob ihr sie mitbringt.
                MD,
            criteria: ['ceremony' => ['free_ceremony']],
            listHeading: 'Locations mit freier Trauung',
            faq: [
                ['question' => 'Ist eine freie Trauung rechtlich gültig?', 'answer' => 'Nein. Die rechtliche Trauung findet im Zivilstandsamt statt, die freie Trauung kommt davor oder danach.'],
                ['question' => 'Wie früh sollten wir die Location buchen?', 'answer' => 'Für beliebte Daten im Sommer am besten ein Jahr im Voraus.'],
            ],
            authorId: $authorId,
            publishedOn: (new \DateTimeImmutable('today'))->format('Y-m-d'),
        ));
    }
}
