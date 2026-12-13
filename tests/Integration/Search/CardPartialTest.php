<?php

declare(strict_types=1);

namespace App\Tests\Integration\Search;

use App\Search\ReadModel\CardPhoto;
use App\Search\ReadModel\ListingCard;
use App\Venues\ValueObject\Award;
use App\Venues\ValueObject\Package;
use App\Venues\ValueObject\PriceLevel;
use App\Venues\ValueObject\VenueKind;
use App\Venues\ValueObject\VenuePlace;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Twig\Environment;

/**
 * The `heading` parameter of `search/_card` (#37). A page that has its own h2 above the cards passes h3; the listing's
 * default stays h2. Rendered on its own, because no page passes `heading` yet. The same goes for the track's tab stop:
 * demo data has no venue with one photo. And the tags (#59): Haupt-Art, at most two Stile, then price and ambience.
 */
final class CardPartialTest extends KernelTestCase
{
    public function test_the_title_is_an_h2_by_default(): void
    {
        $crawler = new Crawler($this->render());

        self::assertCount(1, $crawler->filter('h2.card__title'));
        self::assertCount(0, $crawler->filter('h3'));
    }

    public function test_a_caller_can_make_the_title_an_h3(): void
    {
        $crawler = new Crawler($this->render(['heading' => 'h3']));

        self::assertCount(1, $crawler->filter('h3.card__title'));
        self::assertCount(0, $crawler->filter('h2'));
        self::assertSame(['Premium', 'Beliebte Location'], $crawler->filter('h3.card__title .badge')->each(static fn (Crawler $badge): string => $badge->text()));
        self::assertSame('Schloss Seeburg', $crawler->filter('h3.card__title .card__link')->text());
    }

    public function test_the_default_renders_the_same_html_as_an_explicit_h2(): void
    {
        self::assertSame($this->render(), $this->render(['heading' => 'h2']));
    }

    public function test_a_track_with_one_photo_is_no_tab_stop(): void
    {
        $crawler = new Crawler($this->render(photos: 1));

        self::assertCount(1, $crawler->filter('.carousel__track .carousel__slide'));
        self::assertNull($crawler->filter('.carousel__track')->attr('tabindex'));
    }

    public function test_a_track_with_several_photos_keeps_its_tab_stop(): void
    {
        $crawler = new Crawler($this->render(photos: 3));

        self::assertCount(3, $crawler->filter('.carousel__track .carousel__slide'));
        self::assertSame('0', $crawler->filter('.carousel__track')->attr('tabindex'));
    }

    public function test_only_the_first_slide_keeps_its_alt_text(): void
    {
        $alts = (new Crawler($this->render(photos: 3)))->filter('.carousel__slide img')->each(
            static fn (Crawler $img): ?string => $img->attr('alt'),
        );

        self::assertNotSame('', $alts[0]);
        self::assertNotNull($alts[0]);
        self::assertSame(['', ''], \array_slice($alts, 1));
    }

    public function test_a_distance_adds_a_third_fact(): void
    {
        $crawler = new Crawler($this->render(['distance' => '4 km']));

        $facts = $crawler->filter('.card-facts__item');
        self::assertCount(3, $facts);
        self::assertSame('Entfernung 4 km', $facts->eq(2)->text());
        self::assertCount(2, (new Crawler($this->render()))->filter('.card-facts__item'));
    }

    public function test_the_tags_are_the_main_kind_then_two_styles_then_price_and_ambience(): void
    {
        $card = $this->card(mainKind: VenueKind::Castle->value, styles: ['romantic', 'rustic', 'historic'], priceLevel: PriceLevel::Moderate, ambience: 'Festlich');

        $tags = (new Crawler($this->renderCard($card)))->filter('.card__tags > li');

        self::assertSame(
            ['Schloss & Burg', 'Romantisch', 'Rustikal', 'Preisniveau: Moderat', 'Festlich'],
            $tags->each(static fn (Crawler $tag): string => $tag->text()),
        );
        self::assertCount(5, $tags->filter('.tag'));
    }

    /**
     * D-035 (#77): the Preisniveau is a price, so a Gratis card hides it as the Gratis profile does (S19).
     */
    public function test_a_gratis_card_hides_the_price_level(): void
    {
        $gratis = $this->renderCard($this->card(priceLevel: PriceLevel::Moderate, ambience: 'Festlich', package: Package::Free));
        $standard = $this->renderCard($this->card(priceLevel: PriceLevel::Moderate, package: Package::Standard));

        self::assertSame(['Festlich'], (new Crawler($gratis))->filter('.card__tags > li')->each(static fn (Crawler $tag): string => $tag->text()));
        self::assertStringNotContainsString('Preisniveau', $gratis);
        self::assertSame(['Preisniveau: Moderat'], (new Crawler($standard))->filter('.card__tags > li')->each(static fn (Crawler $tag): string => $tag->text()));
        self::assertCount(0, (new Crawler($this->renderCard($this->card(priceLevel: PriceLevel::Moderate, package: Package::Free))))->filter('.card__tags'));
    }

    /**
     * D-035 (#77): the lean landing-page card (D-031) hides a Gratis venue's Preisniveau as the listing card does.
     */
    public function test_a_gratis_landing_card_hides_the_price_level(): void
    {
        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);
        $tags = static fn (string $html): array => (new Crawler($html))->filter('.card__tags > li')->each(static fn (Crawler $tag): string => $tag->text());

        $gratis = $twig->render('search/landing/_card.html.twig', ['card' => $this->card(mainKind: VenueKind::Castle->value, priceLevel: PriceLevel::Moderate, package: Package::Free)]);
        $standard = $twig->render('search/landing/_card.html.twig', ['card' => $this->card(mainKind: VenueKind::Castle->value, priceLevel: PriceLevel::Moderate, package: Package::Standard)]);
        $gratisWithoutKind = $twig->render('search/landing/_card.html.twig', ['card' => $this->card(priceLevel: PriceLevel::Moderate, package: Package::Free)]);

        self::assertSame(['Schloss & Burg'], $tags($gratis));
        self::assertStringNotContainsString('Preisniveau', $gratis);
        self::assertSame(['Schloss & Burg', 'Preisniveau: Moderat'], $tags($standard));
        self::assertCount(0, (new Crawler($gratisWithoutKind))->filter('.card__tags'));
    }

    public function test_a_card_with_only_a_main_kind_shows_that_one_tag(): void
    {
        $tags = (new Crawler($this->renderCard($this->card(mainKind: VenueKind::FarmBarn->value))))->filter('.card__tags > li');

        self::assertSame(['Bauernhof & Scheune'], $tags->each(static fn (Crawler $tag): string => $tag->text()));
    }

    public function test_every_main_kind_has_its_label_on_the_card(): void
    {
        foreach (VenueKind::cases() as $kind) {
            $tag = (new Crawler($this->renderCard($this->card(mainKind: $kind->value))))->filter('.card__tags .tag');

            self::assertCount(1, $tag);
            self::assertStringNotContainsString('term.kind.', $tag->text(), $kind->value);
        }
    }

    public function test_a_card_without_kind_style_price_and_ambience_has_no_tags(): void
    {
        self::assertCount(0, (new Crawler($this->render()))->filter('.card__tags'));
    }

    /**
     * #74: the selection checkbox joins the page's form by its form attribute, and only a page that passes `pick_form`
     * gets it (the Merkliste, the home page and similar venues do not). The lean landing card (D-031) does the same.
     */
    public function test_the_pick_checkbox_renders_only_with_a_pick_form(): void
    {
        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        foreach (['search/_card.html.twig', 'search/landing/_card.html.twig'] as $template) {
            $without = new Crawler($twig->render($template, ['card' => $this->card()]));
            self::assertCount(0, $without->filter('.card__pick, input[type="checkbox"]'), $template);

            $with = new Crawler($twig->render($template, ['card' => $this->card(), 'pick_form' => 'anfrage-auswahl']));
            $box = $with->filter('.card__top > label.card__pick > input[type="checkbox"][name="nr[]"]');
            self::assertCount(1, $box, $template);
            self::assertSame('1', $box->attr('value'));
            self::assertSame('anfrage-auswahl', $box->attr('form'));
            self::assertSame('Auswählen Schloss Seeburg', preg_replace('/\s+/', ' ', $with->filter('.card__pick')->text()));
        }
    }

    /**
     * @param array<string, string> $context
     */
    private function render(array $context = [], int $photos = 0): string
    {
        return $this->renderCard($this->card($photos), $context);
    }

    /**
     * @param array<string, string> $context
     */
    private function renderCard(ListingCard $card, array $context = []): string
    {
        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        return $twig->render('search/_card.html.twig', ['card' => $card] + $context);
    }

    /**
     * @param list<string> $styles
     */
    private function card(int $photos = 0, ?string $mainKind = null, array $styles = [], ?PriceLevel $priceLevel = null, ?string $ambience = null, Package $package = Package::Premium): ListingCard
    {
        return new ListingCard(
            id: '0190b7a0-0000-7000-8000-000000000001',
            number: 1,
            slug: 'schloss-seeburg',
            name: 'Schloss Seeburg',
            package: $package,
            award: Award::BeliebteLocation,
            capacityMin: 50,
            capacityMax: 450,
            place: new VenuePlace('Stäfa', null, null),
            summary: 'Ein Schloss am See.',
            priceLevel: $priceLevel,
            ambience: $ambience,
            mainKind: $mainKind,
            styles: $styles,
            photos: $photos > 0 ? array_map($this->photo(...), range(1, $photos)) : [],
        );
    }

    private function photo(int $position): CardPhoto
    {
        return CardPhoto::fromRow(1, [
            'id' => \sprintf('0190b7a0-0000-7000-8000-%012d', $position),
            'position' => $position,
            'original_path' => 'originals/1/photo.jpg',
            'width' => 1200,
            'height' => 800,
            'dominant_color' => '#a0a0a0',
            'variants' => ['widths' => [360], 'formats' => ['jpg']],
        ], 'Foto');
    }
}
