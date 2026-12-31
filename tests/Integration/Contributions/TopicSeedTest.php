<?php

declare(strict_types=1);

namespace App\Tests\Integration\Contributions;

use App\Contributions\ReadModel\TopicQuery;
use App\Contributions\ReadModel\TopicRow;
use App\Contributions\ValueObject\TopicState;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The 21 topics of issue 45, as the migration seeds them (#99, R-104).
 */
final class TopicSeedTest extends KernelTestCase
{
    public function test_the_21_topics_stand_in_the_order_of_the_issue(): void
    {
        $expected = [
            ['Hochzeitstorte', 700, 'open'],
            ['Hochzeitsfrisuren', 600, 'open'],
            ['Eheversprechen', 450, 'requested'],
            ['Hochzeitsspiele', 450, 'open'],
            ['Gastgeschenke', 450, 'requested'],
            ['Hochzeitsdeko', 450, 'requested'],
            ['Brautstrauss', 400, 'requested'],
            ['Freie Trauung', 350, 'requested'],
            ['Tischdeko Hochzeit', 300, 'requested'],
            ['Fotobox Hochzeit', 300, 'open'],
            ['Braut-Make-up', 200, 'open'],
            ['Hochzeit planen, Checkliste', 150, 'requested'],
            ['Hochzeitsvideo', 150, 'open'],
            ['Hochzeitslieder', 100, 'open'],
            ['Hochzeitsmenü', 100, 'open'],
            ['Hochzeitsauto', 100, 'open'],
            ['Hochzeitsfotograf Kosten, Fotoideen', 70, 'open'],
            ['Hochzeitsrede', 70, 'requested'],
            ['Hochzeit Kosten, Budget', 60, 'requested'],
            ['Sitzordnung Hochzeit', 60, 'requested'],
            ['Hochzeit DJ Kosten', 50, 'open'],
        ];

        self::assertCount(21, $expected);
        self::assertSame($expected, array_map(
            static fn (TopicRow $row): array => [$row->topic, $row->searchesPerMonth, $row->state->value],
            self::topics(),
        ));
    }

    public function test_one_topic_equals_the_issue_word_for_word(): void
    {
        $topic = array_find(self::topics(), static fn (TopicRow $row): bool => 'Brautstrauss' === $row->topic);

        self::assertNotNull($topic);
        self::assertNull($topic->searchTerm);
        self::assertSame(400, $topic->searchesPerMonth);
        self::assertSame('Floristin', $topic->wantedProfession);
        self::assertSame('Brautstrauss wählen: Tipps der Floristin', $topic->workingTitle);
        self::assertSame(TopicState::Requested, $topic->state);
        self::assertSame([
            'Welche Form passt zu welchem Kleid und welcher Körpergrösse?',
            'Welche Blumen gibt es in welcher Jahreszeit?',
            'Welche Blumen halten Hitze und einen langen Tag aus?',
            'Was kostet ein Brautstrauss?',
            'Wann bestellt man ihn, und was bringt man zum Gespräch mit?',
            'Wie bleibt er am Tag selbst frisch?',
            'Wie passen Anstecker, Haarschmuck und Tischblumen dazu?',
            'Wie lässt sich der Strauss nach der Hochzeit aufbewahren?',
        ], $topic->questions);
    }

    /**
     * @return list<TopicRow>
     */
    private static function topics(): array
    {
        $topics = self::getContainer()->get(TopicQuery::class);
        self::assertInstanceOf(TopicQuery::class, $topics);

        return $topics->all();
    }
}
