<?php

declare(strict_types=1);

namespace App\Tests\Application\Cms;

use App\Admin\ValueObject\AdminRole;
use App\Tests\Support\Admin\AdminSession;
use App\Tests\Support\Venues\DetailVenues;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\Package;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;

/**
 * The back office shows everything and says what the package hides on the public profile (S19, #71 D15): one
 * `.package-notice` line on the cards and pages whose content the package cuts, none when nothing is cut.
 */
final class VenuePackageNoticeTest extends WebTestCase
{
    use AdminSession;
    use Factories;

    private ?Venue $venue = null;

    /**
     * Each line sits in the card that holds the field it names: the languages and the Zapfengeld are term groups of
     * the Hochzeit card (`VenueWeddingData::GROUPS`), so the Merkmale card has no line. The offer (#79) is a
     * Standard field, so the Angebot card has one; the internal Rechnung card has none. #83 made «Häufige Fragen» a
     * list card, which keeps the #71 line.
     */
    public function test_a_gratis_editor_says_what_the_wedding_contact_faq_offer_and_google_cards_hide(): void
    {
        $this->logInAs(AdminRole::Editor);
        $this->venue(Package::Free);

        self::assertSame([
            'wedding' => ['Im Paket Gratis zeigt das Profil die Sprachen des Teams und das Zapfengeld nicht.'],
            'contact' => ['Im Paket Gratis zeigt das Profil Telefon, E-Mail, Website, Instagram und Ansprechperson nicht. Anfragen über das Formular kommen weiterhin an.'],
            'faq' => ['Im Paket Gratis zeigt das Profil die Häufigen Fragen nicht.'],
            'offer' => ['Im Paket Gratis zeigt das Profil das Angebot nicht. Gespeichert bleibt es trotzdem.'],
            'google' => ['Im Paket Gratis zeigt das Profil die Google-Bewertung nicht.'],
        ], $this->noticesByCard());
    }

    public function test_a_premium_editor_shows_no_notice(): void
    {
        $this->logInAs(AdminRole::Editor);
        $this->venue(Package::Premium);

        self::assertSame([], $this->notices(''));
    }

    /**
     * @return iterable<string, array{string, Package, list<string>}>
     */
    public static function pages(): iterable
    {
        yield 'gratis photos' => ['/fotos', Package::Free, ['Im Paket Gratis zeigt das Profil nur das erste Foto. Alle bleiben gespeichert.']];
        yield 'standard photos' => ['/fotos', Package::Standard, ['Im Paket Standard zeigt das Profil nur die ersten 25 Fotos. Alle bleiben gespeichert.']];
        yield 'premium photos' => ['/fotos', Package::Premium, []];
        yield 'gratis rooms' => ['/raeume', Package::Free, ['Im Paket Gratis zeigt das Profil keine Räume. Alle bleiben gespeichert.']];
        yield 'premium rooms' => ['/raeume', Package::Premium, []];
        yield 'gratis documents' => ['/dokumente', Package::Free, ['Im Paket Gratis zeigt das Profil keine PDFs. Alle bleiben gespeichert.']];
        yield 'standard documents' => ['/dokumente', Package::Standard, ['Im Paket Standard zeigt das Profil nur die ersten 3 PDFs. Alle bleiben gespeichert.']];
        yield 'premium documents' => ['/dokumente', Package::Premium, []];
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('pages')]
    public function test_a_media_page_says_what_the_package_hides(string $page, Package $package, array $expected): void
    {
        $this->logInAs(AdminRole::Editor);
        $this->venue($package);

        self::assertSame($expected, $this->notices($page));
    }

    /**
     * @return array<string, list<string>> the notices of each editor card that has one, keyed by `VenueCard` value
     */
    private function noticesByCard(): array
    {
        self::assertNotNull($this->venue);
        $crawler = $this->client->request('GET', '/admin/locations/'.$this->venue->number());
        self::assertResponseIsSuccessful();

        $notices = [];
        $crawler->filter('form.venue-card')->each(static function (Crawler $card) use (&$notices): void {
            $lines = $card->filter('.package-notice')->each(static fn (Crawler $notice): string => $notice->text());
            if ([] !== $lines) {
                $notices[substr((string) $card->attr('aria-labelledby'), \strlen('venue-card-'))] = $lines;
            }
        });

        return $notices;
    }

    private function venue(Package $package): Venue
    {
        $venue = DetailVenues::inCantonOnly();
        if (Package::Free !== $package) {
            $venue->changePackage($package, null);
            $em = self::getContainer()->get(EntityManagerInterface::class);
            self::assertInstanceOf(EntityManagerInterface::class, $em);
            $em->flush();
        }

        return $this->venue = $venue;
    }

    /**
     * @return list<string>
     */
    private function notices(string $page): array
    {
        self::assertNotNull($this->venue);
        $crawler = $this->client->request('GET', '/admin/locations/'.$this->venue->number().$page);
        self::assertResponseIsSuccessful();

        return $crawler->filter('.package-notice')->each(static fn (Crawler $notice): string => $notice->text());
    }
}
