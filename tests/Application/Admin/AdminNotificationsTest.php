<?php

declare(strict_types=1);

namespace App\Tests\Application\Admin;

use App\Admin\Command\NotifyUser;
use App\Admin\ValueObject\AdminRole;
use App\Shared\Uid\EntityId;
use App\Tests\Support\Admin\AdminSession;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;

/**
 * The bell of the top bar (#118, S40): its three JSON addresses and its place in the shell.
 */
final class AdminNotificationsTest extends WebTestCase
{
    use AdminSession;
    use Factories;

    private const string URL = '/admin/api/notifications';

    public function test_the_list_holds_the_viewers_own_and_reading_one_takes_it_off(): void
    {
        $anna = $this->logInAs(AdminRole::Editor)['user']->id();
        $beat = $this->createStaff()['user']->id();
        $this->dispatch(new NotifyUser($anna, 'Für Anna', '/admin/crm/deals'));
        $this->dispatch(new NotifyUser($beat, 'Für Beat', '/admin'));
        $token = $this->token();

        $list = $this->notifications();
        self::assertCount(1, $list);
        self::assertSame(['text', 'path', 'readUrl'], array_keys($list[0]));
        self::assertSame('Für Anna', $list[0]['text']);
        self::assertSame('/admin/crm/deals', $list[0]['path']);

        $this->post($list[0]['readUrl'], $token);

        self::assertResponseStatusCodeSame(204);
        self::assertSame([], $this->notifications());
        self::assertSame(1, $this->unreadOf($beat));
    }

    public function test_another_users_id_and_an_unknown_one_answer_404(): void
    {
        $this->logInAs(AdminRole::Editor);
        $beat = $this->createStaff()['user']->id();
        $this->dispatch(new NotifyUser($beat, 'Für Beat', '/admin'));
        $id = (string) $this->connection->fetchOne('SELECT id FROM admin_notifications WHERE user_id = :user', ['user' => $beat]);
        $token = $this->token();

        $this->post(self::URL.'/'.$id.'/read', $token);
        self::assertResponseStatusCodeSame(404);
        self::assertSame(1, $this->unreadOf($beat));

        $this->post(self::URL.'/'.EntityId::generate().'/read', $token);
        self::assertResponseStatusCodeSame(404);
    }

    public function test_reading_all_leaves_the_other_users_alone(): void
    {
        $anna = $this->logInAs(AdminRole::Editor)['user']->id();
        $beat = $this->createStaff()['user']->id();
        $this->dispatch(new NotifyUser($anna, 'Erste', '/admin'));
        $this->dispatch(new NotifyUser($anna, 'Zweite', '/admin'));
        $this->dispatch(new NotifyUser($beat, 'Für Beat', '/admin'));

        $this->post(self::URL.'/read-all', $this->token());

        self::assertResponseStatusCodeSame(204);
        self::assertSame(0, $this->unreadOf($anna));
        self::assertSame(1, $this->unreadOf($beat));
    }

    public function test_a_missing_token_is_refused(): void
    {
        $anna = $this->logInAs()['user']->id();
        $this->dispatch(new NotifyUser($anna, 'Erste', '/admin'));

        $this->post(self::URL.'/read-all', null);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(1, $this->unreadOf($anna));
    }

    public function test_the_bell_stands_in_the_top_bar_and_the_page_does_not_know_the_count(): void
    {
        $anna = $this->logInAs()['user']->id();
        $this->dispatch(new NotifyUser($anna, 'Erste', '/admin'));

        $crawler = $this->client->request('GET', '/admin');

        $bell = $crawler->filter('.topbar [data-notifications]');
        self::assertCount(1, $bell);
        self::assertCount(0, $crawler->filter('.topbar__actions [data-notifications]'));
        self::assertCount(1, $bell->filter('#'.$bell->filter('button[popovertarget]')->attr('popovertarget').'[popover]'));
        self::assertNotNull($bell->filter('[data-notifications-badge]')->attr('hidden'));
        self::assertStringNotContainsString('Erste', $bell->text());
    }

    private function post(string $url, ?string $token): void
    {
        $this->client->request('POST', $url, server: null === $token ? [] : ['HTTP_X_CSRF_TOKEN' => $token]);
    }

    private function token(): string
    {
        return (string) $this->client->request('GET', '/admin')->filter('meta[name="csrf-token"]')->attr('content');
    }

    /**
     * @return list<array{text: string, path: string, readUrl: string}>
     */
    private function notifications(): array
    {
        $this->client->request('GET', self::URL);
        self::assertResponseIsSuccessful();

        /** @var array{notifications: list<array{text: string, path: string, readUrl: string}>} $answer */
        $answer = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);

        return $answer['notifications'];
    }

    private function unreadOf(string $userId): int
    {
        return (int) $this->connection->fetchOne('SELECT count(*) FROM admin_notifications WHERE user_id = :user AND read_at IS NULL', ['user' => $userId]);
    }
}
