<?php

declare(strict_types=1);

namespace App\Tests\Application\Cms;

use App\Tests\Support\Cms\ResetsContentBlocks;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * The done-when of #75: after `app:cms:import-page-texts` on the fixture, `/zuerich` shows the
 * imported title, meta description, H1, intro, sections and FAQ, and their Markdown links are
 * links. The client shares the test's connection (no reboot), so the import's writes are visible
 * to the request and rolled back.
 */
final class ImportedPageTextsTest extends WebTestCase
{
    use ResetsContentBlocks;

    private const string FIXTURE = __DIR__.'/../../Fixtures/Cms/toni-texte.csv';

    private KernelBrowser $client;
    private Connection $connection;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $this->connection = $connection;
        $this->connection->beginTransaction();
        $this->resetContentBlocks();
    }

    protected function tearDown(): void
    {
        $this->connection->rollBack();
        $this->resetContentBlocks();
        parent::tearDown();
    }

    public function test_the_page_shows_the_imported_texts_and_their_links(): void
    {
        $tester = new CommandTester((new Application($this->client->getKernel()))->find('app:cms:import-page-texts'));
        self::assertSame(Command::SUCCESS, $tester->execute(['file' => self::FIXTURE]), $tester->getDisplay());
        self::assertStringContainsString('Changed: 1,', $tester->getDisplay());

        $crawler = $this->client->request('GET', '/zuerich');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('title', 'Hochzeitslocation Zürich: Säle, Seen und Scheunen');
        self::assertSame(
            'Finde deine Hochzeitslocation in Zürich: vom Saal in der Altstadt bis zur Scheune am Land. Vergleiche Kapazität, Lage und Stil auf einen Blick.',
            $crawler->filter('meta[name="description"]')->attr('content'),
        );
        self::assertSame('Hochzeitslocations in Zürich', trim($crawler->filter('h1')->text()));
        self::assertStringContainsString('Du suchst einen Ort für deine Hochzeit in Zürich?', $crawler->filter('.listing-hero__intro')->text());
        self::assertSame(['Heiraten in der Stadt', 'Feiern am Wasser', 'Ländlich und ruhig'], $crawler->filter('.landing__section h2')->each(static fn ($node): string => trim($node->text())));
        self::assertSame(
            ['Wie früh solltest du die Location reservieren?', 'Gibt es Locations direkt am Wasser?'],
            $crawler->filter('.landing__question summary')->each(static fn ($node): string => trim($node->text())),
        );

        self::assertCount(1, $crawler->filter('.listing-hero__intro a[href="/am-see"]'), 'link in the intro');
        self::assertCount(1, $crawler->filter('.landing__section a[href="/am-see"]'), 'link in a section body');
        self::assertCount(1, $crawler->filter('.landing__question a[href="/am-see"]'), 'link in an FAQ answer');

        $faqPage = array_filter(
            $crawler->filter('script[type="application/ld+json"]')->each(static fn ($node): string => $node->text()),
            static fn (string $json): bool => str_contains($json, '"FAQPage"'),
        );
        self::assertCount(1, $faqPage);
        self::assertStringContainsString('Wie früh solltest du die Location reservieren?', (string) current($faqPage));
    }
}
