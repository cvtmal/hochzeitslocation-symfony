<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The topics of the guides (#99, R-103, R-104): what a professional is asked to write about, with the 21 topics of
 * issue 45 in its order, and the topic of an invitation. A topic with invitations cannot be deleted. Additive.
 */
final class Version20261231203520 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Topics of the guides with their 21 rows, contribution_invitations.topic_id (#99)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE contribution_topics (
                id UUID NOT NULL,
                topic VARCHAR(120) NOT NULL,
                search_term VARCHAR(120) DEFAULT NULL,
                searches_per_month INTEGER NOT NULL,
                wanted_profession VARCHAR(120) NOT NULL,
                working_title VARCHAR(200) NOT NULL,
                questions JSONB DEFAULT '[]' NOT NULL,
                state VARCHAR(20) DEFAULT 'open' NOT NULL,
                created_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                updated_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                CONSTRAINT pk_contribution_topics PRIMARY KEY (id),
                CONSTRAINT chk_contribution_topics_searches_per_month CHECK (searches_per_month >= 0),
                CONSTRAINT chk_contribution_topics_questions CHECK (jsonb_typeof(questions) = 'array'),
                CONSTRAINT chk_contribution_topics_state CHECK (state IN ('open', 'requested', 'in_progress', 'submitted', 'published'))
            )
            SQL);

        $this->addSql(<<<'SQL'
            ALTER TABLE contribution_invitations
                ADD topic_id UUID DEFAULT NULL,
                ADD CONSTRAINT fk_contribution_invitations_topic_id FOREIGN KEY (topic_id) REFERENCES contribution_topics (id) ON DELETE RESTRICT
            SQL);
        $this->addSql('CREATE INDEX idx_contribution_invitations_topic_id ON contribution_invitations (topic_id)');

        // The ids ascend in the order of the issue, which breaks ties between topics with the same number of searches.
        $this->addSql(<<<'SQL'
            INSERT INTO contribution_topics (id, topic, searches_per_month, wanted_profession, working_title, questions, state) VALUES
                (uuidv7(), 'Hochzeitstorte', 700, 'Konditorin', 'Hochzeitstorte: Was eine Konditorin rät',
                 '["Wie gross muss die Torte für wie viele Gäste sein?", "Welche Füllungen und Überzüge halten im Sommer und draussen?", "Wie finden Paare Geschmack und Stil, die zur Feier passen?", "Wann ist der beste Moment für den Anschnitt?", "Was kostet eine Hochzeitstorte, und wovon hängt der Preis ab?", "Wann bestellt man, und wie läuft eine Degustation ab?", "Welche Alternativen gibt es (Dessertbuffet, Cupcakes, Käsetorte)?", "Welchen Fehler siehst du bei Hochzeitstorten immer wieder?"]', 'open'),
                (uuidv7(), 'Hochzeitsfrisuren', 600, 'Coiffeuse', 'Hochzeitsfrisuren, die den ganzen Tag halten',
                 '["Welche Frisur passt zu welcher Haarlänge und Haarstruktur?", "Wie stimmt man die Frisur auf Kleid, Ausschnitt und Schleier ab?", "Was hält bei Hitze, Wind und auf der Tanzfläche?", "Wann ist das Probefrisieren, und was bringt man mit?", "Wie bereitet man das Haar in den Wochen davor vor?", "Wie viel Zeit braucht es am Hochzeitsmorgen?", "Was kostet eine Brautfrisur, auch mit Anfahrt zur Location?", "Was rätst du bei Haarschmuck, Blumen und Extensions?"]', 'open'),
                (uuidv7(), 'Eheversprechen', 450, 'Trauredner', 'Eheversprechen schreiben: Anleitung vom Trauredner',
                 '["Wie fängt man an, wenn man nicht gern schreibt?", "Wie ist ein gutes Eheversprechen aufgebaut?", "Wie lang soll es sein?", "Was rührt die Gäste, und was wirkt peinlich?", "Sollen beide ihr Versprechen vorher kennen oder abstimmen?", "Wie trägt man es vor, ohne den Faden zu verlieren?", "Was tun, wenn die Stimme versagt oder die Tränen kommen?", "Hast du zwei oder drei Formulierungen als Beispiel?"]', 'requested'),
                (uuidv7(), 'Hochzeitsspiele', 450, 'DJ', 'Hochzeitsspiele, die wirklich funktionieren (und welche nicht)',
                 '["Welche Spiele kommen bei Gästen gut an?", "Welche kippen die Stimmung, und warum?", "Wie viele Spiele verträgt ein Abend?", "Wann ist der beste Zeitpunkt im Ablauf?", "Was sollen Trauzeugen bei der Planung beachten?", "Welche Spiele gehen auch mit wenig Platz oder ohne Technik?", "Wie gelingt der Übergang vom Programm zur Party?", "Was sagst du Paaren, die gar keine Spiele wollen?"]', 'open'),
                (uuidv7(), 'Gastgeschenke', 450, 'Hochzeitsplanerin', 'Gastgeschenke, über die sich Gäste freuen',
                 '["Welche Geschenke werden mitgenommen, welche bleiben liegen?", "Was kostet das pro Gast?", "Welche Ideen passen zu welcher Jahreszeit oder Region?", "Wie verbindet man Gastgeschenk, Tischkarte und Deko?", "Was lässt sich selbst machen, und wie viel Zeit braucht das?", "Wann und wo werden sie verteilt?", "Braucht es überhaupt Gastgeschenke?"]', 'requested'),
                (uuidv7(), 'Hochzeitsdeko', 450, 'Floristin oder Dekorateurin', 'Hochzeitsdeko: Was wirkt und was nur kostet',
                 '["Wo lohnt sich Deko am meisten (Trauung, Tisch, Eingang)?", "Wie findet ein Paar sein Farbkonzept?", "Wie stimmt man die Deko auf die Location ab?", "Was lässt sich selbst machen, was besser nicht?", "Was kann man mieten statt kaufen?", "Mit welchem Budget muss man rechnen?", "Wer baut auf und ab, und wann?", "Was verbieten Locations häufig (Kerzen, Konfetti, Nägel)?"]', 'requested'),
                (uuidv7(), 'Brautstrauss', 400, 'Floristin', 'Brautstrauss wählen: Tipps der Floristin',
                 '["Welche Form passt zu welchem Kleid und welcher Körpergrösse?", "Welche Blumen gibt es in welcher Jahreszeit?", "Welche Blumen halten Hitze und einen langen Tag aus?", "Was kostet ein Brautstrauss?", "Wann bestellt man ihn, und was bringt man zum Gespräch mit?", "Wie bleibt er am Tag selbst frisch?", "Wie passen Anstecker, Haarschmuck und Tischblumen dazu?", "Wie lässt sich der Strauss nach der Hochzeit aufbewahren?"]', 'requested'),
                (uuidv7(), 'Freie Trauung', 350, 'Trauredner', 'Freie Trauung: Ablauf und Tipps vom Trauredner',
                 '["Wie läuft eine freie Trauung ab, und wie lange dauert sie?", "Was unterscheidet sie von Standesamt und Kirche, auch rechtlich?", "Wie findet ein Paar die passende Traurednerin oder den Trauredner?", "Wie läuft das Kennenlerngespräch ab?", "Welche Rituale passen, und wie bindet man Gäste ein?", "Was braucht es an der Location (Schatten, Ton, Plan bei Regen)?", "Was kostet eine freie Trauung?", "Wie früh sollte man buchen?"]', 'requested'),
                (uuidv7(), 'Tischdeko Hochzeit', 300, 'Floristin oder Dekorateurin', 'Tischdeko für die Hochzeit: Ideen von der Floristin',
                 '["Was passt zu runden, was zu langen Tischen?", "Wie hoch darf die Deko sein, damit sich Gäste noch sehen?", "Wie viel Platz brauchen Teller, Gläser und Platten?", "Wie stimmt man sie mit der Location und dem Licht ab?", "Welche Blumen und Materialien eignen sich?", "Was kostet Tischdeko pro Tisch?", "Was tun bei Wind und Sonne, wenn draussen gegessen wird?"]', 'requested'),
                (uuidv7(), 'Fotobox Hochzeit', 300, 'Fotograf', 'Fotobox an der Hochzeit: Lohnt sie sich?',
                 '["Für welche Feiern lohnt sich eine Fotobox?", "Wo steht sie am besten, und wann wird sie genutzt?", "Was kostet sie, und worauf achtet man beim Mieten?", "Was macht die Bilder gut (Hintergrund, Licht, Requisiten)?", "Ausdruck vor Ort oder nur digital?", "Was braucht die Location (Strom, Platz, WLAN)?", "Welche Alternativen gibt es (Polaroid, Audio-Gästebuch)?"]', 'open'),
                (uuidv7(), 'Braut-Make-up', 200, 'Visagistin', 'Braut-Make-up, das auf Fotos gut aussieht',
                 '["Wie unterscheidet sich Braut-Make-up vom Alltag?", "Was hält Tränen, Hitze und einen langen Tag aus?", "Was sieht auf Fotos und im Video gut aus?", "Wann ist das Probeschminken, und was bringt man mit?", "Wie bereitet man die Haut in den Wochen davor vor?", "Wie viel Zeit plant man am Hochzeitsmorgen ein?", "Was gehört ins Notfalltäschchen für den Tag?", "Was kostet ein Braut-Make-up?"]', 'open'),
                (uuidv7(), 'Hochzeit planen, Checkliste', 150, 'Hochzeitsplanerin', 'Hochzeit planen: Die Checkliste der Planerin',
                 '["Was erledigt man 12, 6, 3 und 1 Monat vorher?", "Was bucht man zuerst (Location, Datum, Dienstleister)?", "Was wird am häufigsten vergessen?", "Wie teilt man Aufgaben zwischen Paar, Trauzeugen und Familie auf?", "Was gehört in den Ablaufplan des Tages?", "Was braucht einen Plan B?", "Wann lohnt sich eine Planerin, und was übernimmt sie?"]', 'requested'),
                (uuidv7(), 'Hochzeitsvideo', 150, 'Videograf', 'Hochzeitsvideo: Was ein guter Film braucht',
                 '["Was zeigt ein guter Hochzeitsfilm, und wie lang ist er?", "Welche Momente muss man einplanen (Ton der Trauung, Reden)?", "Wie arbeiten Videograf und Fotograf zusammen?", "Was muss die Location erlauben (Drohne, Ton, Licht)?", "Was kostet ein Hochzeitsvideo, und wovon hängt der Preis ab?", "Wie lange dauert es bis zum fertigen Film?", "Was können Paare tun, damit sie vor der Kamera locker sind?"]', 'open'),
                (uuidv7(), 'Hochzeitslieder', 100, 'DJ', 'Hochzeitslieder für Einzug, Eröffnungstanz und Party',
                 '["Welche Lieder passen zu Einzug, Apéro, Essen, Eröffnungstanz und Party?", "Wie stellt ein Paar seine Wunschliste zusammen, ohne die Tanzfläche zu leeren?", "Wie geht man mit gemischten Generationen und Musikgeschmäckern um?", "Was gehört auf die Liste «bitte nicht spielen»?", "Welche Fehler bei der Musikwahl siehst du immer wieder?", "Wie wählt man den Eröffnungstanz, wenn man nicht tanzen kann?", "Wie geht man mit Musikwünschen der Gäste um?"]', 'open'),
                (uuidv7(), 'Hochzeitsmenü', 100, 'Koch oder Caterer', 'Hochzeitsmenü zusammenstellen: Tipps vom Koch',
                 '["Menü, Buffet oder Tavolata: Was passt zu welcher Feier?", "Wie viele Gänge sind sinnvoll?", "Wie geht man mit Allergien, vegetarischen und veganen Gästen um?", "Wie lange darf das Essen dauern, damit die Party nicht zu spät beginnt?", "Was passt zu welcher Jahreszeit?", "Wie läuft ein Probeessen ab?", "Was kostet ein Hochzeitsmenü pro Person, mit und ohne Getränke?", "Was braucht ein externer Caterer von der Location?"]', 'open'),
                (uuidv7(), 'Hochzeitsauto', 100, 'Oldtimer-Vermieter', 'Hochzeitsauto mieten: Darauf achten',
                 '["Mit oder ohne Chauffeur, und was kostet das?", "Welches Auto passt zu welcher Hochzeit?", "Passt das Kleid ins Auto, und was ist bei Regen?", "Wie plant man Route, Zeit und Fotostopp?", "Wie früh muss man reservieren?", "Was ist mit Dekoration am Auto erlaubt?", "Was passiert bei einer Panne?"]', 'open'),
                (uuidv7(), 'Hochzeitsfotograf Kosten, Fotoideen', 70, 'Fotograf', 'Was kostet ein Hochzeitsfotograf, und wie gelingen die Bilder?',
                 '["Woraus setzt sich der Preis zusammen?", "Was ist in einem Paket üblich (Stunden, Bilder, Bearbeitung)?", "Wie plant man den Tag, damit Zeit für gute Bilder bleibt?", "Welche Tageszeit und welche Orte an einer Location eignen sich?", "Was tun bei Regen oder hartem Mittagslicht?", "Wie läuft das Gruppenfoto ohne Chaos ab?", "Woran erkennt ein Paar, ob der Stil zu ihm passt?", "Wann bekommt man die Bilder?"]', 'open'),
                (uuidv7(), 'Hochzeitsrede', 70, 'Trauredner', 'Hochzeitsrede halten: Tipps vom Profi',
                 '["Wie ist eine gute Rede aufgebaut?", "Wie lang darf sie sein?", "Was gehört nicht hinein?", "Wie findet man den passenden Einstieg und Schluss?", "Wie geht man mit Nervosität um?", "Ablesen, Stichworte oder frei?", "Wann im Ablauf ist der beste Moment für Reden?", "Was rätst du Brautvater, Trauzeugin und Paar je im Besonderen?"]', 'requested'),
                (uuidv7(), 'Hochzeit Kosten, Budget', 60, 'Hochzeitsplanerin', 'Was kostet eine Hochzeit in der Schweiz?',
                 '["Was kostet eine Hochzeit in der Schweiz im Schnitt, nach Gästezahl?", "Wie verteilt sich das Budget auf Location, Essen, Musik, Fotos und Kleidung?", "Wo lässt sich sparen, ohne dass es die Gäste merken?", "Wo sollte man nicht sparen?", "Welche Kosten übersehen Paare?", "Wie führt man ein Budget, das hält?", "Was machen Wochentag und Saison beim Preis aus?"]', 'requested'),
                (uuidv7(), 'Sitzordnung Hochzeit', 60, 'Hochzeitsplanerin', 'Sitzordnung: So klappt es ohne Streit',
                 '["Wer sitzt am Brauttisch?", "Wie mischt man Familien und Freundeskreise?", "Runde oder lange Tische, und was heisst das für die Stimmung?", "Wohin mit Kindern, Singles und schwierigen Konstellationen?", "Wann legt man die Sitzordnung fest?", "Wie zeigt man sie den Gästen (Tafel, Tischkarten)?", "Geht es auch ohne feste Sitzordnung?"]', 'requested'),
                (uuidv7(), 'Hochzeit DJ Kosten', 50, 'DJ', 'Was kostet ein Hochzeits-DJ in der Schweiz?',
                 '["Woraus setzt sich der Preis zusammen (Zeit, Technik, Anfahrt, Vorbereitung)?", "Was ist im Preis üblich, was kostet extra?", "Woran erkennt ein Paar ein seriöses Angebot?", "Wann lohnt sich Zusatztechnik wie Licht oder Funkmikrofon?", "Was fragt man im Vorgespräch?", "Wie früh sollte man buchen?", "DJ, Band oder beides?"]', 'open')
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE contribution_invitations DROP topic_id');
        $this->addSql('DROP TABLE contribution_topics');
    }
}
