<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The 22 further topics of issue 45 and the measured search terms of all 43 (R-103, R-104). The numbers are those of
 * Ahrefs from the second addendum; a topic without data has 0. Additive.
 */
final class Version20261231234916 extends AbstractMigration
{
    private const string SEARCH_TERMS = <<<'SQL'
                ('Hochzeitstorte', 'hochzeitstorte'),
                ('Hochzeitsdeko', 'hochzeitsdeko'),
                ('Freie Trauung', 'freie trauung'),
                ('Fotobox Hochzeit', 'fotobox hochzeit'),
                ('Hochzeit planen, Checkliste', 'hochzeit checkliste'),
                ('Hochzeitsmenü', 'hochzeitsmenü'),
                ('Hochzeitsauto', 'hochzeitsauto'),
                ('Hochzeit Kosten, Budget', 'hochzeit kosten'),
                ('Sitzordnung Hochzeit', 'sitzordnung hochzeit'),
                ('Polterabend', 'polterabend'),
                ('Zivil heiraten', 'zivile trauung'),
                ('Boho-Hochzeit', 'boho hochzeit'),
                ('Hochzeitsmessen', 'hochzeitsmesse'),
                ('Elopement', 'elopement'),
                ('Heiraten in Zürich', 'heiraten zürich'),
                ('Heiraten in der Schweiz', 'heiraten in der schweiz'),
                ('Trauredner finden', 'trauredner'),
                ('Hochzeitsapéro', 'hochzeitsapero'),
                ('Winterhochzeit', 'winterhochzeit'),
                ('Hochzeit absagen oder verschieben', 'hochzeitsversicherung'),
                ('Tagesablauf einer Hochzeit', 'ablauf hochzeit'),
                ('Was kostet eine Hochzeitslocation?', 'hochzeitslocation kosten'),
                ('Hochzeit auf der Alp oder in der Berghütte', 'heiraten in den bergen'),
                ('Hochzeit mit Kindern', 'kinderbetreuung hochzeit'),
                ('Hochzeit im Zelt', 'hochzeitszelt'),
                ('Heiraten in Bern', 'heiraten bern'),
                ('Heiraten in Basel', 'heiraten basel'),
                ('Heiraten in Luzern', 'heiraten luzern'),
                ('Kirchlich heiraten', 'kirchliche trauung')
        SQL;

    public function getDescription(): string
    {
        return 'The topics 22 to 43 of the guides and the search terms (GH-45)';
    }

    public function up(Schema $schema): void
    {
        // The ids ascend in the order of the addendum and lie behind the first 21, which breaks ties as the issue ranks them.
        $this->addSql(<<<'SQL'
            INSERT INTO contribution_topics (id, topic, searches_per_month, wanted_profession, working_title, questions, state) VALUES
                (uuidv7(), 'Polterabend', 600, 'Eventplaner oder DJ', 'Polterabend: Ideen, Ablauf und passende Orte',
                 '["Was ist ein Polterabend heute, und worin unterscheidet er sich vom Junggesellenabschied?", "Wer organisiert ihn, und wer wird eingeladen?", "Welche Orte eignen sich, und was muss ein Ort dafür bieten?", "Welche Programmpunkte kommen gut an, welche nicht?", "Wie lange vor der Hochzeit findet er am besten statt?", "Was kostet ein Polterabend, und wer bezahlt?", "Welchen Fehler siehst du immer wieder?"]', 'open'),
                (uuidv7(), 'Zivil heiraten', 100, 'Hochzeitsplanerin', 'Zivil heiraten in der Schweiz: Ablauf, Kosten, Dokumente',
                 '["Welche Schritte gibt es von der Anmeldung bis zur Trauung, und wie lange dauern sie?", "Welche Dokumente braucht ein Paar, und wo bekommt es sie?", "Was kostet die zivile Trauung, im Amt und an einem besonderen Trauort?", "Wie läuft die Trauung selbst ab, und wie lange dauert sie?", "Wie viele Gäste dürfen dabei sein, und was ist im Trauzimmer erlaubt?", "Wie verbindet man die Trauung mit Apéro und Feier am selben Tag?", "Was überrascht Paare am häufigsten?"]', 'open'),
                (uuidv7(), 'Boho-Hochzeit', 200, 'Dekorateurin oder Hochzeitsplanerin', 'Boho-Hochzeit: Stil, Deko und passende Locations',
                 '["Woran erkennt man eine Boho-Hochzeit, und was gehört nicht dazu?", "Welche Farben, Blumen und Materialien prägen den Stil?", "Welche Arten von Locations passen, und welche eher nicht?", "Wie setzt man den Stil mit kleinem Budget um?", "Was gilt für Kleid, Anzug und Frisur?", "Wie verhindert man, dass es beliebig oder überladen wirkt?", "Wo liegt der Unterschied zu Vintage und Rustikal?"]', 'open'),
                (uuidv7(), 'Hochzeitsmessen', 350, 'Hochzeitsplanerin', 'Hochzeitsmessen in der Schweiz: Lohnt sich der Besuch?',
                 '["Welche Messen gibt es in der Schweiz, und worin unterscheiden sie sich?", "Für wen lohnt sich ein Besuch, und in welcher Phase der Planung?", "Wie bereitet man sich vor, damit man nicht überrollt wird?", "Welche Fragen sollte man an den Ständen stellen?", "Wie geht man mit Messe-Rabatten und Druck zum Abschluss um?", "Was bringt man mit, und was nimmt man mit nach Hause?"]', 'open'),
                (uuidv7(), 'Elopement', 150, 'Fotograf oder Trauredner', 'Elopement in der Schweiz: zu zweit heiraten',
                 '["Was ist ein Elopement, und für wen passt es?", "Wie verbindet man es mit der rechtlich gültigen Ziviltrauung?", "Welche Orte in der Schweiz eignen sich, und was braucht es dort (Bewilligung, Zugang)?", "Wie sieht ein Tagesablauf aus?", "Was kostet ein Elopement im Vergleich zu einer Feier mit Gästen?", "Wie sagt man es Familie und Freunden, und wie bezieht man sie später ein?", "Was geht bei Wetter und Bergen oft schief?"]', 'open'),
                (uuidv7(), 'Heiraten in Zürich', 150, 'Hochzeitsplanerin aus der Region', 'Heiraten in Zürich: Trauung, Apéro und Feier',
                 '["Wo kann man in Stadt und Kanton zivil heiraten, und wie früh muss man reservieren?", "Welche Trauorte sind besonders gefragt, und was kosten sie?", "Wo passt der Apéro direkt nach der Trauung?", "Wie plant man den Weg von der Trauung zur Feier?", "Was ist in der Stadt anders als auf dem Land (Lärm, Parkplätze, Zeiten)?", "Welche Orte eignen sich für Fotos zwischen Trauung und Feier?", "Was sollte ein Paar von ausserhalb wissen?"]', 'open'),
                (uuidv7(), 'Heiraten in der Schweiz', 100, 'Hochzeitsplanerin', 'Heiraten in der Schweiz: für Paare aus dem Ausland und Zugezogene',
                 '["Wer darf in der Schweiz heiraten, und ab welchem Alter?", "Welche Dokumente brauchen Paare ohne Schweizer Pass oder mit Wohnsitz im Ausland?", "Wie lange dauert das Verfahren, und woran scheitert es am häufigsten?", "Wird die Ehe im Heimatland anerkannt, und was muss man dafür tun?", "In welcher Sprache findet die Trauung statt, und braucht es Übersetzer?", "Was kostet es, und welche Fristen gelten?"]', 'open'),
                (uuidv7(), 'Trauredner finden', 300, 'Trauredner', 'Trauredner finden: Worauf es ankommt',
                 '["Was macht ein Trauredner, und was nicht?", "Woran erkennt man beim ersten Gespräch, ob es passt?", "Wie läuft die Zusammenarbeit vom Kennenlernen bis zur Zeremonie ab?", "Was kostet ein Trauredner, und was ist im Preis enthalten?", "Wie früh sollte man anfragen?", "Kann auch eine Freundin oder ein Verwandter die Trauung halten, und was rätst du dann?", "Welche Fragen sollte ein Paar unbedingt stellen?"]', 'open'),
                (uuidv7(), 'Hochzeitsapéro', 150, 'Caterer', 'Hochzeitsapéro: Planung, Mengen und passende Orte',
                 '["Wie lange dauert ein Apéro, und wann ist der beste Zeitpunkt?", "Wie viel Essen und Getränke rechnet man pro Gast?", "Was passt im Sommer, was im Winter?", "Welche Orte eignen sich, drinnen und draussen?", "Was braucht es bei Hitze oder Regen?", "Was kostet ein Apéro pro Person, und wovon hängt der Preis ab?", "Wie unterhält man die Gäste, während das Paar Fotos macht?"]', 'open'),
                (uuidv7(), 'Winterhochzeit', 90, 'Hochzeitsplanerin oder Fotograf', 'Winterhochzeit: Was anders ist und worauf es ankommt',
                 '["Welche Vorteile hat eine Hochzeit im Winter?", "Welche Locations eignen sich, und was müssen sie bieten?", "Wie plant man den Tag bei früher Dunkelheit, auch für die Fotos?", "Wie kommen Gäste bei Schnee sicher an und wieder weg?", "Was gilt für Kleidung, Deko und Blumen?", "Wo spart man im Winter, und wo wird es teurer?", "Was ist dein Plan B bei schlechtem Wetter?"]', 'open'),
                (uuidv7(), 'Hochzeit absagen oder verschieben', 100, 'Versicherungsberater oder Hochzeitsplanerin', 'Hochzeit absagen oder verschieben: Vertrag und Versicherung',
                 '["Was steht in einem üblichen Vertrag mit Location und Dienstleistern zu Storno und Verschiebung?", "Welche Kosten kommen bei einer Absage auf das Paar zu?", "Was deckt eine Hochzeitsversicherung, und was nicht?", "Für wen lohnt sie sich, und was kostet sie?", "Wie geht man vor, wenn man verschieben muss?", "Worauf achtet man vor der Unterschrift?"]', 'open'),
                (uuidv7(), 'Tagesablauf einer Hochzeit', 40, 'Hochzeitsplanerin', 'Tagesablauf einer Hochzeit: ein Zeitplan, der hält',
                 '["Wie sieht ein bewährter Ablauf von der Vorbereitung bis zur Party aus?", "Wie viel Zeit braucht jeder Teil (Trauung, Apéro, Fotos, Essen)?", "Wo entstehen die häufigsten Verzögerungen?", "Wie plant man Puffer ein, ohne dass Leerlauf entsteht?", "Wer hat am Tag den Zeitplan in der Hand?", "Wie ändert sich der Ablauf bei Trauung am Vormittag oder am späten Nachmittag?", "Hast du einen Beispiel-Zeitplan?"]', 'open'),
                (uuidv7(), 'Locationbesichtigung', 0, 'Hochzeitsplanerin oder DJ', 'Locationbesichtigung: die Fragen, die am Abend zählen',
                 '["Welche Fragen stellt man zu Sperrstunde und Lautstärke, und welche Werte braucht eine Party?", "Was prüft man bei Tanzfläche, Bar und Raumaufteilung?", "Worauf achtet man bei Lüftung, Strom und vorhandener Technik?", "Hat das Paar die Location für sich allein, und warum ist das wichtig?", "Was klärt man zu Anreise, Parkplätzen, Shuttle und Übernachtung?", "Wie früh muss man reservieren, je nach Wochentag und Saison?", "Hast du eine Checkliste zum Mitnehmen?"]', 'open'),
                (uuidv7(), 'Was kostet eine Hochzeitslocation?', 40, 'Hochzeitsplanerin', 'Was kostet eine Hochzeitslocation in der Schweiz?',
                 '["Wie setzen sich die Kosten zusammen (Miete, Menü, Getränke, Personal)?", "In welchen Bereichen liegen die Preise, nach Art der Location und Region?", "Welche Zuschläge übersehen Paare (Zapfengeld, Verlängerung, Reinigung)?", "Was ist günstiger: Pauschale pro Person oder Miete plus Verbrauch?", "Wie stark wirken Wochentag und Saison?", "Wo kann man sparen, ohne dass es die Gäste merken?", "Wie vergleicht man zwei Offerten sauber?"]', 'open'),
                (uuidv7(), 'Hochzeit auf der Alp oder in der Berghütte', 20, 'Hüttenwirt oder Fotograf', 'Heiraten auf der Alp: was im Berg anders ist',
                 '["Was macht eine Feier auf der Alp besonders?", "Wie kommen Gäste, Essen und Technik hinauf?", "Wie viele Gäste sind realistisch, und wo schlafen sie?", "Was gilt bei Strom, Wasser und Musik?", "Wie plant man mit dem Wetter, und was ist der Plan B?", "In welchen Monaten ist es überhaupt möglich?", "Was kostet es im Vergleich zu einer Location im Tal?"]', 'open'),
                (uuidv7(), 'Hochzeit mit Kindern', 20, 'Kinderbetreuerin', 'Hochzeit mit Kindern: so feiern alle mit',
                 '["Kinder einladen oder nicht: wie entscheidet und kommuniziert man das?", "Was brauchen Kinder je nach Alter an einem langen Tag?", "Wie läuft eine Kinderbetreuung ab, und was kostet sie?", "Was muss die Location bieten (Raum, Spielplatz, Sicherheit)?", "Wie bindet man Kinder in Trauung und Feier ein?", "Wie löst man Essen und Schlafen am Abend?"]', 'open'),
                (uuidv7(), 'Trauungsarten im Vergleich', 0, 'Trauredner', 'Zivil, kirchlich oder frei? Die Trauungsarten im Vergleich',
                 '["Worin unterscheiden sich die drei Arten rechtlich und im Ablauf?", "Welche ist in der Schweiz Pflicht, und in welcher Reihenfolge?", "Was kostet jede Art?", "Welche Orte sind bei welcher Art möglich?", "Für welches Paar passt welche Art?", "Wie kombiniert man sie am selben Tag?"]', 'open'),
                (uuidv7(), 'Hochzeit im Zelt', 200, 'Zeltvermieter', 'Hochzeit im Zelt: Kosten, Bewilligung, passende Orte',
                 '["Welche Zeltarten gibt es, und für wie viele Gäste?", "Was kostet ein Zelt mit Boden, Heizung und Licht?", "Braucht es eine Bewilligung, und wer holt sie ein?", "Was muss der Platz bieten (Untergrund, Strom, Wasser, Zufahrt)?", "Wie lange dauern Auf- und Abbau?", "Was gilt bei Wind, Regen und Lautstärke?", "Wann ist ein Zelt die bessere Wahl als ein Saal?"]', 'open'),
                (uuidv7(), 'Heiraten in Bern', 60, 'Hochzeitsplanerin aus der Region', 'Heiraten in Bern: Trauung, Apéro und Feier',
                 '["Wo kann man in Stadt und Kanton zivil heiraten, und wie früh reserviert man?", "Welche Trauorte sind besonders gefragt?", "Wo passt der Apéro nach der Trauung?", "Wie plant man den Weg von der Stadt aufs Land?", "Welche Orte eignen sich für Fotos?", "Was ist in Bern anders als anderswo?"]', 'open'),
                (uuidv7(), 'Heiraten in Basel', 30, 'Hochzeitsplanerin aus der Region', 'Heiraten in Basel: Trauung, Apéro und Feier',
                 '["Wo kann man in Basel-Stadt und Baselland zivil heiraten, und wie früh reserviert man?", "Welche Trauorte sind besonders gefragt?", "Wo passt der Apéro, auch am Rhein?", "Wie plant man den Weg von der Stadt ins Baselbiet?", "Welche Orte eignen sich für Fotos?", "Was ist in Basel anders als anderswo?"]', 'open'),
                (uuidv7(), 'Heiraten in Luzern', 20, 'Hochzeitsplanerin aus der Region', 'Heiraten in Luzern: Trauung, Apéro und Feier',
                 '["Wo kann man in Stadt und Kanton zivil heiraten, und wie früh reserviert man?", "Welche Trauorte sind besonders gefragt?", "Wo passt der Apéro, auch auf dem See?", "Wie plant man den Weg zu einer Location am Ufer oder in den Bergen?", "Welche Orte eignen sich für Fotos?", "Was ist in Luzern anders als anderswo?"]', 'open'),
                (uuidv7(), 'Kirchlich heiraten', 50, 'Pfarrperson', 'Kirchlich heiraten: Kirche, Ablauf und die Feier danach',
                 '["Welche Voraussetzungen gelten, je nach Konfession?", "Wie findet man eine Kirche, auch ausserhalb der eigenen Gemeinde?", "Wie läuft das Traugespräch ab, und wie früh meldet man sich?", "Wie viel können Paare an der Feier selbst gestalten (Musik, Texte, Ablauf)?", "Was kostet eine kirchliche Trauung?", "Wie weit darf die Location von der Kirche entfernt sein, damit der Tag funktioniert?", "Was gilt, wenn nur eine Person Mitglied ist?"]', 'open')
            SQL);

        $this->addSql(\sprintf(<<<'SQL'
            UPDATE contribution_topics t SET search_term = s.term
            FROM (VALUES
            %s
            ) AS s (topic, term)
            WHERE t.topic = s.topic AND t.search_term IS NULL
            SQL, self::SEARCH_TERMS));
    }

    public function down(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            DELETE FROM contribution_topics WHERE topic IN ('Polterabend', 'Zivil heiraten', 'Boho-Hochzeit', 'Hochzeitsmessen', 'Elopement', 'Heiraten in Zürich', 'Heiraten in der Schweiz', 'Trauredner finden', 'Hochzeitsapéro', 'Winterhochzeit', 'Hochzeit absagen oder verschieben', 'Tagesablauf einer Hochzeit', 'Locationbesichtigung', 'Was kostet eine Hochzeitslocation?', 'Hochzeit auf der Alp oder in der Berghütte', 'Hochzeit mit Kindern', 'Trauungsarten im Vergleich', 'Hochzeit im Zelt', 'Heiraten in Bern', 'Heiraten in Basel', 'Heiraten in Luzern', 'Kirchlich heiraten')
            SQL);
        $this->addSql(\sprintf(<<<'SQL'
            UPDATE contribution_topics t SET search_term = NULL
            FROM (VALUES
            %s
            ) AS s (topic, term)
            WHERE t.topic = s.topic AND t.search_term = s.term
            SQL, self::SEARCH_TERMS));
    }
}
