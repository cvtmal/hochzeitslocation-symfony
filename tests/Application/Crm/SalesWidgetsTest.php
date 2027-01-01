<?php

declare(strict_types=1);

namespace App\Tests\Application\Crm;

use App\Admin\Entity\AdminUser;
use App\Admin\ValueObject\AdminRole;
use App\Crm\Entity\Deal;
use App\Factory\AdminUserFactory;
use App\Factory\CompanyFactory;
use App\Factory\DealFactory;
use App\Factory\TaskFactory;
use App\Tests\Support\Admin\AdminSession;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;

/**
 * The sales person's day on the dashboard (S42): the viewer's own rows, each linked to its deal, and no amount (S33).
 */
final class SalesWidgetsTest extends WebTestCase
{
    use AdminSession;
    use ClockSensitiveTrait;
    use Factories;

    private const int TASKS = 2;
    private const int WITHOUT_STEP = 3;
    private const int MINE = 4;

    /**
     * @return iterable<string, array{AdminRole}>
     */
    public static function roles(): iterable
    {
        yield 'Mitarbeiter' => [AdminRole::Editor];
        yield 'Admin' => [AdminRole::Admin];
    }

    #[DataProvider('roles')]
    public function test_the_cards_show_the_viewers_day_and_link_the_deals(AdminRole $role): void
    {
        self::mockTime('2026-12-15 10:00:00 UTC');
        ['user' => $me] = $this->logInAs($role);
        $other = AdminUserFactory::createOne();
        $premium = $this->deal('Seehotel Bellerive', 'Premium 2027', 'offer', '2026-12-03', $me);
        $standard = $this->deal('Gutshof Lindenhalde', 'Standard 2027', 'contacted', '2026-12-14', $me);
        $this->deal('Gewonnen AG', 'Premium 2027', 'won', '2026-12-02', $me);
        TaskFactory::createOne(['title' => 'Vertrag senden', 'deal' => $premium, 'assignee' => $me, 'dueOn' => new \DateTimeImmutable('2026-12-14')]);
        $foreign = $this->deal('Fremd AG', 'Premium 2027', 'offer', '2026-12-01', $other);
        $this->deal('Fremd ohne Schritt', 'Premium 2027', 'new', '2026-12-01', $other);
        $this->deal('Fremd gewonnen', 'Premium 2027', 'won', '2026-12-02', $other);
        TaskFactory::createOne(['title' => 'Fremde', 'deal' => $foreign, 'assignee' => $other, 'dueOn' => new \DateTimeImmutable('2026-12-14')]);

        $widgets = $this->client->request('GET', '/admin')->filter('.widget');
        $tasks = $widgets->eq(self::TASKS);
        $without = $widgets->eq(self::WITHOUT_STEP);
        $mine = $widgets->eq(self::MINE);

        self::assertSame('Heute an deinen Deals', $tasks->filter('h2')->text());
        self::assertSame(['Vertrag senden · Premium 2027'], $this->texts($tasks, 'li.task-widget__row .crm-list__detail'));
        self::assertSame('Überfällig', $tasks->filter('.pill')->text());
        self::assertSame(['Seehotel Bellerive' => '/admin/crm/deals/'.$premium->id()], $this->links($tasks));

        self::assertSame('Deals ohne nächsten Schritt', $without->filter('h2')->text());
        self::assertSame(['Standard 2027 · Kontaktiert'], $this->texts($without, 'li.task-widget__row .crm-list__detail'));
        self::assertSame(['Gutshof Lindenhalde' => '/admin/crm/deals/'.$standard->id()], $this->links($without));

        self::assertSame('Meine Deals', $mine->filter('h2')->text());
        self::assertSame('Diesen Monat gewonnen: 1', $mine->filter('.widget__head-link')->text());
        self::assertSame('Am längsten in ihrer Phase', $mine->filter('p.task-widget__row')->text());
        self::assertSame(['Premium 2027 · Angebot gesendet', 'Standard 2027 · Kontaktiert'], $this->texts($mine, 'li.task-widget__row .crm-list__detail'));
        self::assertSame(['seit 12 Tagen', 'seit 1 Tag'], $this->texts($mine, 'li.task-widget__row > .muted'));
        self::assertSame(
            ['Seehotel Bellerive' => '/admin/crm/deals/'.$premium->id(), 'Gutshof Lindenhalde' => '/admin/crm/deals/'.$standard->id()],
            $this->links($mine),
        );
    }

    #[DataProvider('roles')]
    public function test_no_amount_is_on_the_dashboard(AdminRole $role): void
    {
        self::mockTime('2026-12-15 10:00:00 UTC');
        ['user' => $me] = $this->logInAs($role);
        $open = $this->deal('Seehotel Bellerive', 'Premium 2027', 'offer', '2026-12-03', $me, 360000);
        $this->deal('Gutshof Lindenhalde', 'Premium 2027', 'new', '2026-12-03', $me, 360000);
        $this->deal('Gewonnen AG', 'Premium 2027', 'won', '2026-12-02', $me, 360000);
        TaskFactory::createOne(['deal' => $open, 'assignee' => $me, 'dueOn' => new \DateTimeImmutable('2026-12-14')]);

        $page = $this->client->request('GET', '/admin')->filter('main')->text();

        self::assertStringContainsString('Seehotel Bellerive', $page);
        self::assertStringNotContainsString('CHF', $page);
        self::assertStringNotContainsString("3'600", $page);
    }

    public function test_a_card_shows_five_and_says_how_many_there_are(): void
    {
        self::mockTime('2026-12-15 10:00:00 UTC');
        ['user' => $me] = $this->logInAs(AdminRole::Editor);
        foreach (range(1, 6) as $number) {
            $this->deal('Location '.$number, 'Premium 2027', 'new', '2026-12-03', $me);
        }

        $widgets = $this->client->request('GET', '/admin')->filter('.widget');
        $without = $widgets->eq(self::WITHOUT_STEP);
        $mine = $widgets->eq(self::MINE);

        self::assertCount(5, $without->filter('li.task-widget__row'));
        self::assertSame('5 von 6', $without->filter('.widget__head-link')->text());
        self::assertCount(5, $mine->filter('li.task-widget__row'));
        self::assertSame('Diesen Monat gewonnen: 0', $mine->filter('.widget__head-link')->text());
    }

    private function deal(string $company, string $name, string $stage, string $entered, AdminUser $owner, ?int $amountRappen = null): Deal
    {
        return DealFactory::new()
            ->inStage($stage, new \DateTimeImmutable($entered.' 10:00:00 UTC'))
            ->create(['company' => CompanyFactory::createOne(['name' => $company]), 'name' => $name, 'owner' => $owner, 'amountRappen' => $amountRappen]);
    }

    /**
     * @return list<string>
     */
    private function texts(Crawler $widget, string $selector): array
    {
        return $widget->filter($selector)->each(static fn (Crawler $node): string => $node->text());
    }

    /**
     * @return array<string, string|null>
     */
    private function links(Crawler $widget): array
    {
        $links = [];
        foreach ($widget->filter('a')->each(static fn (Crawler $link): array => [$link->text(), $link->attr('href')]) as [$text, $href]) {
            $links[$text] = $href;
        }

        return $links;
    }
}
