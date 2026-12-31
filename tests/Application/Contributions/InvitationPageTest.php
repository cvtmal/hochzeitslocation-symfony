<?php

declare(strict_types=1);

namespace App\Tests\Application\Contributions;

use App\Contributions\Event\InvitationStateChanged;
use App\Contributions\ValueObject\InvitationKind;
use App\Contributions\ValueObject\InvitationState;
use App\Contributions\ValueObject\InvitationToken;
use App\Factory\InvitationFactory;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Zenstruck\Foundry\Test\Factories;

/**
 * /einladung/{token} (#95, R-87, R-88): who is greeted, when the state becomes `opened`, and the one 404 page.
 */
final class InvitationPageTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;

    private KernelBrowser $client;
    private Connection $connection;

    protected function setUp(): void
    {
        self::mockTime('2027-01-01 10:00:00 UTC');
        $this->client = self::createClient();
        $this->client->disableReboot();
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

    public function test_the_first_visit_greets_and_opens_and_the_second_changes_nothing(): void
    {
        $token = InvitationFactory::createOne()->token();
        $published = [];
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->addListener(InvitationStateChanged::class, static function (InvitationStateChanged $event) use (&$published): void {
            $published[] = $event->state;
        });

        $this->client->request('GET', '/einladung/'.$token);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Empfiehl eine Location, die du aus eigener Erfahrung kennst');
        self::assertSelectorTextContains('main', 'Hallo Anna');
        self::assertStringNotContainsString('Muster', (string) $this->client->getResponse()->getContent());
        self::assertSelectorTextContains('main', 'Erfahrungsbericht');
        $this->assertPersonal();
        self::assertSame(['opened', '2027-01-01'], $this->activity($token));

        self::mockTime('2027-01-05 10:00:00 UTC');
        $this->client->request('GET', '/einladung/'.$token);

        self::assertResponseIsSuccessful();
        self::assertSame(['opened', '2027-01-01'], $this->activity($token));
        self::assertSame([InvitationState::Opened], $published);
    }

    #[DataProvider('previews')]
    public function test_a_link_preview_does_not_open(string $userAgent): void
    {
        $token = InvitationFactory::createOne()->token();

        $this->client->request('GET', '/einladung/'.$token, server: ['HTTP_USER_AGENT' => $userAgent]);

        self::assertResponseIsSuccessful();
        self::assertSame(['open', null], $this->activity($token));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function previews(): iterable
    {
        yield 'WhatsApp' => ['WhatsApp/2.23.20.0'];
        yield 'Googlebot' => ['Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'];
    }

    public function test_a_guide_has_its_own_start_page(): void
    {
        $token = InvitationFactory::createOne(['kind' => InvitationKind::Guide])->token();

        $this->client->request('GET', '/einladung/'.$token);

        self::assertSelectorTextSame('h1', 'Zeig Paaren, was du als Profi weisst');
        self::assertSelectorExists('a[href$="/schritt/1"]');
    }

    public function test_every_unusable_token_gets_the_same_page_that_names_nobody(): void
    {
        $tokens = [
            'kurz',
            InvitationToken::generate(),
            InvitationFactory::new()->locked()->create()->token(),
            InvitationFactory::new()->expired()->create()->token(),
        ];

        foreach ($tokens as $token) {
            $this->client->request('GET', '/einladung/'.$token);

            self::assertResponseStatusCodeSame(404);
            self::assertSelectorTextSame('h1', 'Dieser Link ist nicht mehr gültig');
            $body = (string) $this->client->getResponse()->getContent();
            self::assertStringNotContainsString('Anna', $body);
            self::assertStringNotContainsString($token, $body);
            $this->assertPersonal();
        }
    }

    private function assertPersonal(): void
    {
        self::assertResponseHeaderSame('X-Robots-Tag', 'noindex, nofollow');
        self::assertResponseHeaderSame('Cache-Control', 'no-store, private');
        self::assertSelectorExists('meta[name="robots"][content="noindex, nofollow"]');
        self::assertSelectorNotExists('link[hreflang]');
    }

    /**
     * @return array{string, ?string} the state and the day of the last activity
     */
    private function activity(string $token): array
    {
        $row = $this->connection->fetchAssociative('SELECT state, last_activity_at FROM contribution_invitations WHERE token = ?', [$token]);
        self::assertIsArray($row);

        return [(string) $row['state'], null === $row['last_activity_at'] ? null : substr((string) $row['last_activity_at'], 0, 10)];
    }
}
