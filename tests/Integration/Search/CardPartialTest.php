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
 * demo data has no venue with one photo. And the last line (#59): Haupt-Art and the first Stil.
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
        self::assertSame(['Premium'], $crawler->filter('h3.card__title .badge')->each(static fn (Crawler $badge): string => $badge->text()));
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

    public function test_a_distance_adds_a_second_fact(): void
    {
        $crawler = new Crawler($this->render(['distance' => '4 km']));

        $facts = $crawler->filter('.card-facts__item');
        self::assertCount(2, $facts);
        self::assertSame('Entfernung 4 km', $facts->eq(1)->text());
        self::assertCount(1, (new Crawler($this->render()))->filter('.card-facts__item'));
    }

    public function test_the_last_line_is_the_main_kind_and_the_first_style(): void
    {
        $card = $this->card(mainKind: VenueKind::Castle->value, styles: ['romantic', 'rustic', 'historic'], priceLevel: PriceLevel::Moderate, ambience: 'Festlich');

        foreach ($this->bothCards($card) as $template => $html) {
            self::assertSame(
                ['Schloss & Burg', 'Romantisch'],
                (new Crawler($html))->filter('.card__tags > li')->each(static fn (Crawler $tag): string => $tag->text()),
                $template,
            );
        }
    }

    /**
     * D-035 (#77) hides a Gratis venue's Preisniveau. No card shows one since the photo cards, whatever the package; nor
     * the guests, the summary and the ambience.
     */
    public function test_no_card_shows_a_price_level_guests_summary_or_ambience(): void
    {
        foreach ([Package::Free, Package::Standard, Package::Premium] as $package) {
            foreach ($this->bothCards($this->card(priceLevel: PriceLevel::Moderate, ambience: 'Festlich', package: $package)) as $template => $html) {
                foreach (['Preisniveau', 'Moderat', 'Festlich', '450', 'Ein Schloss am See.'] as $text) {
                    self::assertStringNotContainsString($text, $html, $template);
                }
            }
        }
    }

    public function test_a_card_with_only_a_main_kind_shows_that_one_tag(): void
    {
        $tags = (new Crawler($this->renderCard($this->card(mainKind: VenueKind::FarmBarn->value))))->filter('.card__tags > li');

        self::assertSame(['Bauernhof & Scheune'], $tags->each(static fn (Crawler $tag): string => $tag->text()));
    }

    public function test_every_main_kind_has_its_label_on_the_card(): void
    {
        foreach (VenueKind::cases() as $kind) {
            $tag = (new Crawler($this->renderCard($this->card(mainKind: $kind->value))))->filter('.card__tags li');

            self::assertCount(1, $tag);
            self::assertStringNotContainsString('term.kind.', $tag->text(), $kind->value);
        }
    }

    public function test_a_card_without_kind_style_price_and_ambience_has_no_tags(): void
    {
        self::assertCount(0, (new Crawler($this->render()))->filter('.card__tags'));
    }

    public function test_a_recommended_venue_carries_its_badge_after_premium(): void
    {
        foreach ([[Package::Premium, true, ['Premium', 'Von Profis empfohlen']], [Package::Free, true, ['Von Profis empfohlen']], [Package::Premium, false, ['Premium']], [Package::Free, false, []]] as [$package, $recommended, $expected]) {
            foreach ($this->bothCards($this->card(package: $package, expertRecommended: $recommended)) as $template => $html) {
                $card = new Crawler($html);
                self::assertSame($expected, $card->filter('.card__title > .card__badges > .badge')->each(static fn (Crawler $badge): string => $badge->text()), $template);
                self::assertCount([] === $expected ? 0 : 1, $card->filter('.card__badges'), $template);
            }
        }
    }

    /**
     * Couples collect with the heart and ask from the Merkliste, so a card has no checkbox (#74 had one).
     */
    public function test_the_heart_is_the_cards_only_control(): void
    {
        foreach ($this->bothCards($this->card()) as $template => $html) {
            $card = new Crawler($html);
            self::assertCount(1, $card->filter('.card__top button[data-merken]'), $template);
            self::assertCount(0, $card->filter('input[type="checkbox"]'), $template);
        }
    }

    /**
     * @return array<string, string> template => HTML
     */
    private function bothCards(ListingCard $card): array
    {
        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        return [
            'search/_card.html.twig' => $twig->render('search/_card.html.twig', ['card' => $card]),
            'search/landing/_card.html.twig' => $twig->render('search/landing/_card.html.twig', ['card' => $card]),
        ];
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
    private function card(int $photos = 0, ?string $mainKind = null, array $styles = [], ?PriceLevel $priceLevel = null, ?string $ambience = null, Package $package = Package::Premium, bool $expertRecommended = false): ListingCard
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
            expertRecommended: $expertRecommended,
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
