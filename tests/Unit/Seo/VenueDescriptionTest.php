<?php

declare(strict_types=1);

namespace App\Tests\Unit\Seo;

use App\Geo\ValueObject\Canton;
use App\Seo\ValueObject\VenueDescriptionFacts;
use App\Seo\VenueDescription;
use App\Shared\Twig\SwissFormatExtension;
use App\Venues\ReadModel\VenueSnippetFacts;
use App\Venues\ValueObject\VenueKind;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Loader\YamlFileLoader;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Component\Translation\Translator;

/**
 * R-62 to R-64 with the site's own German catalogues.
 */
final class VenueDescriptionTest extends TestCase
{
    private const string CLOSING = ' Jetzt Fotos ansehen und anfragen.';
    private const string LONG_NAME = 'Kulturschloss Seeblick mit Gästehaus am Park und Hotel zur alten Mühle samt Orangerie und Kapelle';

    public function test_the_example_of_the_requirement(): void
    {
        $text = $this->build(self::facts());

        self::assertSame('Schloss Seeblick in Spiez: Schloss am Thunersee für bis zu 150 Gäste, mit freier Trauung und Übernachtung. Jetzt Fotos ansehen und anfragen.', $text);
        self::assertSame(140, mb_strlen($text));
    }

    /**
     * @return iterable<string, array{VenueDescriptionFacts, string}>
     */
    public static function parts(): iterable
    {
        $highlights = ', mit freier Trauung und Übernachtung.'.self::CLOSING;
        $rest = ' für bis zu 150 Gäste'.$highlights;

        yield 'no town, a canton' => [self::facts(town: null), 'Schloss Seeblick im Kanton Bern: Schloss am Thunersee'.$rest];
        yield 'no town, Liechtenstein' => [self::facts(town: null, canton: Canton::LI), 'Schloss Seeblick in Liechtenstein: Schloss am Thunersee'.$rest];
        yield 'no place' => [self::facts(town: null, canton: null), 'Schloss Seeblick: Schloss am Thunersee'.$rest];
        yield 'no kind' => [self::facts(kind: null), 'Schloss Seeblick in Spiez: Hochzeitslocation am Thunersee'.$rest];
        yield 'no region, a main Lage' => [self::facts(setting: 'mountains', snippet: self::snippet(region: null)), 'Schloss Seeblick in Spiez: Schloss in den Bergen'.$rest];
        yield 'the lake before the main Lage' => [self::facts(setting: 'mountains'), 'Schloss Seeblick in Spiez: Schloss am Thunersee'.$rest];
        yield 'an area with a phrase' => [self::facts(setting: 'mountains', snippet: self::snippet(region: ['emmental', 'Emmental', false])), 'Schloss Seeblick in Spiez: Schloss im Emmental'.$rest];
        yield 'an area without a phrase' => [self::facts(setting: 'forest', snippet: self::snippet(region: ['mittelland', 'Mittelland', false])), 'Schloss Seeblick in Spiez: Schloss im Wald'.$rest];
        yield 'neither region nor main Lage' => [self::facts(snippet: self::snippet(region: null)), 'Schloss Seeblick in Spiez: Schloss'.$rest];
        yield 'no guests' => [self::facts(guests: null), 'Schloss Seeblick in Spiez: Schloss am Thunersee'.$highlights];
        yield 'a number with four digits' => [self::facts(guests: 1500), "Schloss Seeblick in Spiez: Schloss am Thunersee für bis zu 1'500 Gäste".$highlights];

        $start = 'Schloss Seeblick in Spiez: Schloss am Thunersee für bis zu 150 Gäste';
        yield 'no highlight' => [self::facts(snippet: self::snippet([])), $start.'.'.self::CLOSING];
        yield 'free ceremony' => [self::facts(snippet: self::snippet(['ceremony'])), $start.', mit freier Trauung.'.self::CLOSING];
        yield 'outdoors' => [self::facts(snippet: self::snippet(['outdoors'])), $start.', mit Platz im Freien.'.self::CLOSING];
        yield 'overnight' => [self::facts(snippet: self::snippet(['overnight'])), $start.', mit Übernachtung.'.self::CLOSING];
        yield 'garden' => [self::facts(snippet: self::snippet(['garden'])), $start.', mit Garten.'.self::CLOSING];
        yield 'all four' => [self::facts(snippet: self::snippet(['ceremony', 'outdoors', 'overnight', 'garden'])), $start.', mit freier Trauung und Platz im Freien.'.self::CLOSING];

        yield 'nothing but the name' => [
            self::facts(town: null, canton: null, kind: null, guests: null, snippet: self::snippet([], null)),
            'Schloss Seeblick: Hochzeitslocation.'.self::CLOSING,
        ];
    }

    #[DataProvider('parts')]
    public function test_a_missing_fact_is_left_out(VenueDescriptionFacts $facts, string $expected): void
    {
        self::assertSame($expected, $this->build($facts));
    }

    /**
     * R-63, in its order: Abschluss, second Besonderheit, first, Lage, then the cut.
     *
     * @return iterable<string, array{string, string, int}>
     */
    public static function longNames(): iterable
    {
        $guests = ' für bis zu 150 Gäste';

        yield 'the Abschluss' => ['Kulturschloss Seeblick mit Gästehaus', ' in Spiez: Schloss am Thunersee'.$guests.', mit freier Trauung und Übernachtung.', 126];
        yield 'and the second Besonderheit' => ['Kulturschloss Seeblick mit Gästehaus am Park und Hotel zur alten Mühle', ' in Spiez: Schloss am Thunersee'.$guests.', mit freier Trauung.', 143];
        yield 'and the first' => [self::LONG_NAME, ' in Spiez: Schloss am Thunersee'.$guests.'.', 150];
        yield 'and the Lage' => [self::LONG_NAME.' mit Hof', ' in Spiez: Schloss'.$guests.'.', 145];
        yield 'then it is cut at a word' => [self::LONG_NAME.' sowie Seminarzentrum und Weinkeller', ' in Spiez: Schloss…', 152];
    }

    #[DataProvider('longNames')]
    public function test_a_long_text_drops_its_parts_in_order(string $name, string $end, int $length): void
    {
        $text = $this->build(self::facts(name: $name));

        self::assertSame($name.$end, $text);
        self::assertSame($length, mb_strlen($text));
    }

    /**
     * @return iterable<string, array{string, string, int}>
     */
    public static function summaries(): iterable
    {
        yield 'too short to reach 120' => ['Mit Park.', self::CLOSING.' Mit Park.', 105];
        yield 'without the Abschluss when both do not fit' => [
            "Ein heller Saal mit Blick auf den Park\nund eine grosse Terrasse am Wasser.",
            ' Ein heller Saal mit Blick auf den Park und eine grosse Terrasse am Wasser.',
            136,
        ];
        yield 'up to the last sentence that fits' => [
            'Ein heller Saal mit Blick auf den Park, die Reben und den alten Dorfkern. Dazu eine grosse Terrasse und eine Küche.',
            ' Ein heller Saal mit Blick auf den Park, die Reben und den alten Dorfkern.',
            135,
        ];
        yield 'up to a word when a sentence would end before 120' => [
            'Ein heller Saal mit Blick auf den Park, eine grosse Terrasse und eine Küche, die mit Zutaten aus dem Dorf kocht.',
            ' Ein heller Saal mit Blick auf den Park, eine grosse Terrasse und eine Küche, die mit Zutaten…',
            155,
        ];
    }

    #[DataProvider('summaries')]
    public function test_a_short_sentence_is_filled_up_with_the_short_text(string $summary, string $end, int $length): void
    {
        $text = $this->build(self::facts('Remise Rebhalde', 'Bollingen', Canton::SG, VenueKind::Restaurant, guests: 80, summary: $summary, snippet: self::snippet([], null)));

        self::assertSame('Remise Rebhalde in Bollingen: Restaurant für bis zu 80 Gäste.'.$end, $text);
        self::assertSame($length, mb_strlen($text));
    }

    private static function facts(
        string $name = 'Schloss Seeblick',
        ?string $town = 'Spiez',
        ?Canton $canton = Canton::BE,
        ?VenueKind $kind = VenueKind::Castle,
        ?string $setting = null,
        ?int $guests = 150,
        string $summary = '',
        ?VenueSnippetFacts $snippet = null,
    ): VenueDescriptionFacts {
        return new VenueDescriptionFacts($name, $town, $canton, $kind, $setting, $guests, $summary, $snippet ?? self::snippet());
    }

    /**
     * @param list<string>                     $highlights
     * @param array{string, string, bool}|null $region     slug, name, is a lake
     */
    private static function snippet(array $highlights = ['ceremony', 'overnight'], ?array $region = ['thunersee', 'Thunersee', true]): VenueSnippetFacts
    {
        return new VenueSnippetFacts(
            \in_array('ceremony', $highlights, true),
            \in_array('outdoors', $highlights, true),
            \in_array('overnight', $highlights, true),
            \in_array('garden', $highlights, true),
            $region[0] ?? null,
            $region[1] ?? null,
            $region[2] ?? false,
        );
    }

    private function build(VenueDescriptionFacts $facts): string
    {
        $translator = new Translator('de');
        $translator->addLoader('yaml', new YamlFileLoader());
        foreach (['seo', 'venues', 'geo'] as $domain) {
            $translator->addResource('yaml', __DIR__.'/../../../translations/'.$domain.'+intl-icu.de.yaml', 'de', $domain.'+intl-icu');
        }

        return (new VenueDescription($translator, new SwissFormatExtension(new LocaleSwitcher('de', []))))->build($facts);
    }
}
