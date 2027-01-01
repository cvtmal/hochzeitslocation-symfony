<?php

declare(strict_types=1);

namespace App\Tests\Application\Crm;

use App\Admin\ValueObject\AdminRole;
use App\Crm\Entity\DealOffer;
use App\Crm\ValueObject\OfferToken;
use App\Factory\AdminUserFactory;
use App\Factory\CompanyFactory;
use App\Factory\DealFactory;
use App\Factory\DealOfferFactory;
use App\Venues\ValueObject\Package;
use Doctrine\DBAL\Connection;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;

/**
 * /angebot/{token} (#119, S38): what the page shows, the one 404 page, the limit, and that the token stays secret.
 */
final class OfferPageTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;

    private const string NOW = '2027-01-01 10:00:00 UTC';

    private KernelBrowser $client;
    private Connection $connection;

    protected function setUp(): void
    {
        self::mockTime(self::NOW);
        $this->client = self::createClient();
        $this->client->disableReboot();
        foreach (['cache.offer_view', 'cache.offer_confirm'] as $name) {
            $pool = self::getContainer()->get($name);
            self::assertInstanceOf(CacheItemPoolInterface::class, $pool);
            $pool->clear();
        }
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $this->connection = $connection;
        $this->connection->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->connection->rollBack();
        parent::tearDown();
    }

    public function test_the_page_shows_the_offer(): void
    {
        $offer = $this->offer();

        $this->client->request('GET', '/angebot/'.$offer->token());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Dein Angebot');
        self::assertSelectorTextSame('.offer-page__venue', 'Schloss Seeblick');
        self::assertSame(['Premium', "CHF 1'200 zzgl. MwSt."], \array_slice($this->facts(), 0, 2));
        self::assertStringStartsWith('12 Monate ab der Aktivierung.', $this->facts()[2]);
        self::assertSelectorTextContains('.offer-page__until', '30.06.2027');
        self::assertSelectorTextSame('main form button[type="submit"]', 'Angebot bestätigen');
        self::assertSelectorCount(6, 'main form .inquiry-form__control:not([required])');
        self::assertStringNotContainsString($offer->recipientEmail(), (string) $this->client->getResponse()->getContent());
        $this->assertPersonal();
    }

    public function test_a_later_change_of_the_deal_does_not_change_the_offer(): void
    {
        $offer = $this->offer();
        $this->connection->executeStatement("UPDATE crm_deals SET amount_rappen = 990000, package = 'standard' WHERE id = ?", [$offer->deal()->id()]);

        $this->client->request('GET', '/angebot/'.$offer->token());

        self::assertSame(['Premium', "CHF 1'200 zzgl. MwSt."], \array_slice($this->facts(), 0, 2));
    }

    public function test_the_last_second_still_opens(): void
    {
        $token = $this->offer()->token();

        self::mockTime(new \DateTimeImmutable(self::NOW)->modify(\sprintf('+%d days -1 second', DealOffer::VALID_DAYS)));
        $this->client->request('GET', '/angebot/'.$token);
        self::assertResponseIsSuccessful();

        self::mockTime('+2 seconds');
        $this->client->request('GET', '/angebot/'.$token);
        self::assertResponseStatusCodeSame(404);
    }

    public function test_every_dead_link_gets_the_same_page_that_names_nobody(): void
    {
        $company = CompanyFactory::createOne(['name' => 'Schloss Seeblick']);
        $deleted = DealOfferFactory::createOne(['deal' => DealFactory::new(['company' => $company])]);
        $this->connection->executeStatement('DELETE FROM crm_deals WHERE id = ?', [$deleted->deal()->id()]);
        $tokens = [
            'malformed' => 'kurz',
            'unknown' => OfferToken::generate(),
            'replaced' => DealOfferFactory::new(['deal' => DealFactory::new(['company' => $company])])->replaced()->create()->token(),
            'expired' => DealOfferFactory::new(['deal' => DealFactory::new(['company' => $company])])->expired()->create()->token(),
            'lost' => DealOfferFactory::createOne(['deal' => DealFactory::new(['company' => $company])->inStage('lost', new \DateTimeImmutable(self::NOW))])->token(),
            'deleted' => $deleted->token(),
        ];

        foreach ($tokens as $case => $token) {
            $this->client->request('GET', '/angebot/'.$token);

            self::assertResponseStatusCodeSame(404, $case);
            self::assertSelectorTextSame('h1', 'Dieser Link ist nicht mehr gültig', $case);
            self::assertSelectorExists('main a[href="mailto:hallo@hochzeitslocation.ch"]', $case);
            $body = (string) $this->client->getResponse()->getContent();
            self::assertStringNotContainsString('Seeblick', $body, $case);
            self::assertStringNotContainsString($token, $body, $case);
            $this->assertPersonal();
        }
    }

    public function test_no_address_below_a_link_puts_the_token_into_the_log(): void
    {
        // The confirmation at the end gives an administrator the task «Rechnung stellen».
        AdminUserFactory::createOne(['role' => AdminRole::Admin]);
        $token = $this->offer()->token();
        $log = tempnam(sys_get_temp_dir(), 'offer-log-');
        self::assertIsString($log);
        $before = ini_set('error_log', $log);
        self::assertIsString($before);

        try {
            foreach ([
                ['POST', '', 422], ['PUT', '', 303], ['GET', '/', 301], ['GET', '/a/b', 303], ['GET', '/a%0Ab', 303],
                // Not UTF-8: a route with the option utf8 never matches these.
                ['GET', '/%FF', 303], ['GET', '%FF', 404],
            ] as [$method, $path, $status]) {
                $this->client->request($method, '/angebot/'.$token.$path);
                self::assertResponseStatusCodeSame($status, $method.' '.$path);
                self::assertResponseHeaderSame('Referrer-Policy', 'strict-origin');
                $this->client->request($method, '/angebot/unbekannter-link'.$path);
                // The router itself takes a trailing slash away, before it looks at the token.
                self::assertResponseStatusCodeSame('/' === $path ? 301 : 404, $method.' '.$path);
            }

            $this->client->request('POST', '/angebot/'.$token, ['offer_confirmation' => ['_token' => 'csrf-token']], server: ['HTTP_SEC_FETCH_SITE' => 'same-origin']);
            self::assertResponseStatusCodeSame(303);

            // Proves that this file is where the log goes. The test client ignores the policy and would send the referer.
            $this->client->getHistory()->clear();
            $this->client->request('GET', '/gibt/es/nicht');
            self::assertResponseStatusCodeSame(404);
        } finally {
            ini_set('error_log', $before);
            $written = (string) file_get_contents($log);
            unlink($log);
        }

        self::assertStringContainsString('/gibt/es/nicht', $written);
        self::assertStringNotContainsString($token, $written);
        self::assertStringNotContainsString('unbekannter-link', $written);
    }

    public function test_the_addresses_share_one_limit_per_client_ip(): void
    {
        $token = $this->offer()->token();
        for ($i = 1; $i <= 30; ++$i) {
            $this->get('/angebot/unbekannt', '10.0.0.6');
            $this->get('/angebot/unbekannt/x', '10.0.0.6');
            self::assertResponseStatusCodeSame(404, 'round '.$i);
        }

        foreach (['/angebot/'.$token, '/angebot/'.$token.'/x'] as $url) {
            $this->get($url, '10.0.0.6');

            self::assertResponseStatusCodeSame(429);
            self::assertMatchesRegularExpression('/^[1-9][0-9]*$/', (string) $this->client->getResponse()->headers->get('Retry-After'));
            self::assertResponseHeaderSame('X-Robots-Tag', 'noindex, nofollow');
            self::assertResponseHeaderSame('Cache-Control', 'no-store, private');
        }

        $this->get('/angebot/'.$token, '10.0.0.7');
        self::assertResponseIsSuccessful();
    }

    private function offer(): DealOffer
    {
        return DealOfferFactory::createOne([
            'deal' => DealFactory::new(['company' => CompanyFactory::new(['name' => 'Schloss Seeblick'])]),
            'package' => Package::Premium,
            'amountRappen' => 120000,
        ]);
    }

    private function get(string $url, string $ip): void
    {
        $this->client->request('GET', $url, server: ['REMOTE_ADDR' => $ip]);
    }

    /**
     * @return list<string>
     */
    private function facts(): array
    {
        return $this->client->getCrawler()->filter('.offer-page__facts dd')->each(static fn ($node): string => $node->text());
    }

    private function assertPersonal(): void
    {
        self::assertResponseHeaderSame('X-Robots-Tag', 'noindex, nofollow');
        self::assertResponseHeaderSame('Cache-Control', 'no-store, private');
        self::assertSelectorExists('meta[name="robots"][content="noindex, nofollow"]');
        self::assertSelectorNotExists('link[hreflang]');
        self::assertSame([], $this->client->getResponse()->headers->getCookies());
    }
}
