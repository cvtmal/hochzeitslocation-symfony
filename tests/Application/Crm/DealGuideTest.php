<?php

declare(strict_types=1);

namespace App\Tests\Application\Crm;

use App\Admin\ValueObject\AdminRole;
use App\Tests\Support\Admin\AdminSession;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Translation\TranslatorBagInterface;
use Zenstruck\Foundry\Test\Factories;

/**
 * The guide for new sales people: one page in German, one in Hungarian.
 */
final class DealGuideTest extends WebTestCase
{
    use AdminSession;
    use Factories;

    private const string GERMAN = '/admin/crm/deals/anleitung';
    private const string HUNGARIAN = '/admin/crm/deals/anleitung/hu';

    #[TestWith([self::GERMAN])]
    #[TestWith([self::HUNGARIAN])]
    public function test_anonymous_is_sent_to_the_login(string $url): void
    {
        $this->client->request('GET', $url);

        self::assertResponseRedirects('/admin/login');
    }

    #[TestWith(['/admin/crm/deals'])]
    #[TestWith(['/admin/crm/deals?ansicht=liste'])]
    public function test_board_and_list_link_to_the_guide(string $url): void
    {
        $this->logInAs(AdminRole::Editor);

        $links = $this->client->request('GET', $url)->filter('.deal-header a[href="'.self::GERMAN.'"]');

        self::assertSame(['Hilfe'], $links->each(static fn ($link): string => $link->text()));
    }

    /**
     * @param list<string> $sections
     */
    #[TestWith([self::GERMAN, 'de', 'Anleitung', ['Der Weg', 'Dein Teil', 'Nach dem Ja', 'Ein Jahr später', 'Dein Tag'], self::HUNGARIAN, 'hu', 'Magyar'])]
    #[TestWith([self::HUNGARIAN, 'hu', 'Útmutató', ['Az út', 'A te feladatod', 'Az igen után', 'Egy évvel később', 'A napod'], self::GERMAN, 'de', 'Deutsch'])]
    public function test_an_editor_reads_the_guide_and_changes_its_language(string $url, string $language, string $title, array $sections, string $otherUrl, string $otherLanguage, string $otherLabel): void
    {
        $this->logInAs(AdminRole::Editor);

        $page = $this->client->request('GET', $url);

        self::assertResponseIsSuccessful();
        self::assertSame('de', $page->filter('html')->attr('lang'));
        self::assertSame([[$language, $title]], $page->filter('h1')->extract(['lang', '_text']));
        $guide = $page->filter('main .deal-guide[lang="'.$language.'"]');
        self::assertSame($sections, $guide->filter('h2')->each(static fn ($heading): string => $heading->text()));
        self::assertStringContainsString('{offer.link}', $guide->text());
        self::assertStringNotContainsString('guide.', $guide->text());
        self::assertSame(['Neu', 'Kontaktiert', 'Angebot gesendet', 'Gewonnen', 'Verloren'], $guide->filter('.guide-path .pill')->extract(['_text']));
        self::assertCount(0, $guide->filter('a, button, input'), 'The buttons of the guide are pictures.');
        self::assertCount(0, $guide->filter('.btn:not([role="img"][aria-label])'), 'A drawn button has a name.');
        self::assertLessThan(190, \count(preg_split('/\s+/', $guide->text()) ?: []), 'The guide explains by pictures.');
        self::assertSame([[$otherUrl, $otherLanguage, $otherLanguage, $otherLabel]], $page->filter('.page-header__actions a')->extract(['href', 'lang', 'hreflang', '_text']));
    }

    /**
     * `hu` is no enabled locale, so no other check reads its catalogue, and a missing key would show German.
     */
    public function test_both_languages_have_the_same_texts(): void
    {
        $translator = self::getContainer()->get('translator');
        self::assertInstanceOf(TranslatorBagInterface::class, $translator);
        $keys = static fn (string $language): array => array_values(array_filter(
            array_keys($translator->getCatalogue($language)->all('crm')),
            static fn (string $key): bool => str_starts_with($key, 'guide.'),
        ));

        self::assertNotEmpty($keys('de'));
        self::assertSame($keys('de'), $keys('hu'));
    }
}
