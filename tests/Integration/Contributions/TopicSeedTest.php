<?php

declare(strict_types=1);

namespace App\Tests\Integration\Contributions;

use App\Contributions\ReadModel\TopicQuery;
use App\Contributions\ReadModel\TopicRow;
use App\Contributions\ValueObject\TopicState;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The 43 topics of issue 45, as two migrations seed them (#99, GH-45, R-104).
 */
final class TopicSeedTest extends KernelTestCase
{
    public function test_the_43_topics_stand_in_the_ranking_of_the_issue(): void
    {
        $expected = [
            ['Hochzeitstorte', 700, 'hochzeitstorte', 'open'],
            ['Hochzeitsfrisuren', 600, null, 'open'],
            ['Polterabend', 600, 'polterabend', 'open'],
            ['Eheversprechen', 450, null, 'requested'],
            ['Hochzeitsspiele', 450, null, 'open'],
            ['Gastgeschenke', 450, null, 'requested'],
            ['Hochzeitsdeko', 450, 'hochzeitsdeko', 'requested'],
            ['Brautstrauss', 400, null, 'requested'],
            ['Freie Trauung', 350, 'freie trauung', 'requested'],
            ['Hochzeitsmessen', 350, 'hochzeitsmesse', 'open'],
            ['Tischdeko Hochzeit', 300, null, 'requested'],
            ['Fotobox Hochzeit', 300, 'fotobox hochzeit', 'open'],
            ['Trauredner finden', 300, 'trauredner', 'open'],
            ['Braut-Make-up', 200, null, 'open'],
            ['Boho-Hochzeit', 200, 'boho hochzeit', 'open'],
            ['Hochzeit im Zelt', 200, 'hochzeitszelt', 'open'],
            ['Hochzeit planen, Checkliste', 150, 'hochzeit checkliste', 'requested'],
            ['Hochzeitsvideo', 150, null, 'open'],
            ['Elopement', 150, 'elopement', 'open'],
            ['Heiraten in Zürich', 150, 'heiraten zürich', 'open'],
            ['Hochzeitsapéro', 150, 'hochzeitsapero', 'open'],
            ['Hochzeitslieder', 100, null, 'open'],
            ['Hochzeitsmenü', 100, 'hochzeitsmenü', 'open'],
            ['Hochzeitsauto', 100, 'hochzeitsauto', 'open'],
            ['Zivil heiraten', 100, 'zivile trauung', 'open'],
            ['Heiraten in der Schweiz', 100, 'heiraten in der schweiz', 'open'],
            ['Hochzeit absagen oder verschieben', 100, 'hochzeitsversicherung', 'open'],
            ['Winterhochzeit', 90, 'winterhochzeit', 'open'],
            ['Hochzeitsfotograf Kosten, Fotoideen', 70, null, 'open'],
            ['Hochzeitsrede', 70, null, 'requested'],
            ['Hochzeit Kosten, Budget', 60, 'hochzeit kosten', 'requested'],
            ['Sitzordnung Hochzeit', 60, 'sitzordnung hochzeit', 'requested'],
            ['Heiraten in Bern', 60, 'heiraten bern', 'open'],
            ['Hochzeit DJ Kosten', 50, null, 'open'],
            ['Kirchlich heiraten', 50, 'kirchliche trauung', 'open'],
            ['Tagesablauf einer Hochzeit', 40, 'ablauf hochzeit', 'open'],
            ['Was kostet eine Hochzeitslocation?', 40, 'hochzeitslocation kosten', 'open'],
            ['Heiraten in Basel', 30, 'heiraten basel', 'open'],
            ['Hochzeit auf der Alp oder in der Berghütte', 20, 'heiraten in den bergen', 'open'],
            ['Hochzeit mit Kindern', 20, 'kinderbetreuung hochzeit', 'open'],
            ['Heiraten in Luzern', 20, 'heiraten luzern', 'open'],
            ['Locationbesichtigung', 0, null, 'open'],
            ['Trauungsarten im Vergleich', 0, null, 'open'],
        ];

        self::assertCount(43, $expected);
        self::assertSame($expected, array_map(
            static fn (TopicRow $row): array => [$row->topic, $row->searchesPerMonth, $row->searchTerm, $row->state->value],
            self::topics(),
        ));
    }

    public function test_no_topic_is_there_twice(): void
    {
        $names = array_map(static fn (TopicRow $row): string => mb_strtolower($row->topic), self::topics());

        self::assertSame(array_values(array_unique($names)), $names);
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

    public function test_one_topic_of_the_addendum_equals_it_word_for_word(): void
    {
        $topic = array_find(self::topics(), static fn (TopicRow $row): bool => 'Locationbesichtigung' === $row->topic);

        self::assertNotNull($topic);
        self::assertSame('Hochzeitsplanerin oder DJ', $topic->wantedProfession);
        self::assertSame('Locationbesichtigung: die Fragen, die am Abend zählen', $topic->workingTitle);
        self::assertSame([
            'Welche Fragen stellt man zu Sperrstunde und Lautstärke, und welche Werte braucht eine Party?',
            'Was prüft man bei Tanzfläche, Bar und Raumaufteilung?',
            'Worauf achtet man bei Lüftung, Strom und vorhandener Technik?',
            'Hat das Paar die Location für sich allein, und warum ist das wichtig?',
            'Was klärt man zu Anreise, Parkplätzen, Shuttle und Übernachtung?',
            'Wie früh muss man reservieren, je nach Wochentag und Saison?',
            'Hast du eine Checkliste zum Mitnehmen?',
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
