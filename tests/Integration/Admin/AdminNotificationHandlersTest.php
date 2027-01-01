<?php

declare(strict_types=1);

namespace App\Tests\Integration\Admin;

use App\Admin\Command\MarkAllNotificationsRead;
use App\Admin\Command\MarkNotificationRead;
use App\Admin\Command\NotifyUser;
use App\Admin\Exception\NotificationNotFound;
use App\Admin\ReadModel\UnreadNotification;
use App\Admin\ReadModel\UnreadNotificationsQuery;
use App\Factory\AdminUserFactory;
use App\Tests\Support\Admin\RollsBackDatabase;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Zenstruck\Foundry\Test\Factories;

/**
 * The bell's three commands and its list (#118, S40). A user reads and marks only their own.
 */
final class AdminNotificationHandlersTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use RollsBackDatabase;

    public function test_a_notification_is_in_the_list_of_its_user_only(): void
    {
        $anna = AdminUserFactory::createOne()->id();
        $beat = AdminUserFactory::createOne()->id();

        $this->dispatch(new NotifyUser($anna, 'Schloss Seeblick hat bestätigt.', '/admin/crm/deals'));

        $list = $this->unread($anna);
        self::assertCount(1, $list);
        self::assertSame('Schloss Seeblick hat bestätigt.', $list[0]->text);
        self::assertSame('/admin/crm/deals', $list[0]->path);
        self::assertSame([], $this->unread($beat));
    }

    public function test_the_newest_comes_first(): void
    {
        $anna = AdminUserFactory::createOne()->id();

        self::mockTime('2027-01-01 09:00:00');
        $this->dispatch(new NotifyUser($anna, 'Erste', '/admin'));
        self::mockTime('2027-01-01 10:00:00');
        $this->dispatch(new NotifyUser($anna, 'Zweite', '/admin'));

        self::assertSame(['Zweite', 'Erste'], $this->texts($anna));
    }

    public function test_reading_one_takes_it_off_the_list_and_keeps_the_first_time(): void
    {
        $anna = AdminUserFactory::createOne()->id();
        $this->dispatch(new NotifyUser($anna, 'Erste', '/admin'));
        $id = $this->unread($anna)[0]->id;
        $this->dispatch(new NotifyUser($anna, 'Zweite', '/admin'));

        self::mockTime('2027-01-01 09:00:00');
        $this->dispatch(new MarkNotificationRead($id, $anna));
        $readAt = $this->readAt($id);
        self::mockTime('2027-01-01 10:00:00');
        $this->dispatch(new MarkNotificationRead($id, $anna));

        self::assertSame(['Zweite'], $this->texts($anna));
        self::assertNotNull($readAt);
        self::assertSame($readAt, $this->readAt($id));
    }

    public function test_nobody_reads_the_notification_of_another_user(): void
    {
        $anna = AdminUserFactory::createOne()->id();
        $beat = AdminUserFactory::createOne()->id();
        $this->dispatch(new NotifyUser($beat, 'Für Beat', '/admin'));

        try {
            $this->dispatch(new MarkNotificationRead($this->unread($beat)[0]->id, $anna));
            self::fail('The id of another user was accepted.');
        } catch (HandlerFailedException $failure) {
            self::assertCount(1, $failure->getWrappedExceptions(NotificationNotFound::class));
        }

        self::assertSame(['Für Beat'], $this->texts($beat));
    }

    public function test_reading_all_leaves_the_other_users_alone(): void
    {
        $anna = AdminUserFactory::createOne()->id();
        $beat = AdminUserFactory::createOne()->id();
        $this->dispatch(new NotifyUser($anna, 'Erste', '/admin'));
        $this->dispatch(new NotifyUser($anna, 'Zweite', '/admin'));
        $this->dispatch(new NotifyUser($beat, 'Für Beat', '/admin'));

        $this->dispatch(new MarkAllNotificationsRead($anna));

        self::assertSame([], $this->unread($anna));
        self::assertSame(['Für Beat'], $this->texts($beat));
    }

    public function test_none_of_the_commands_is_audited(): void
    {
        $anna = AdminUserFactory::createOne()->id();
        $before = $this->auditRows();

        $this->dispatch(new NotifyUser($anna, 'Erste', '/admin'));
        $this->dispatch(new MarkNotificationRead($this->unread($anna)[0]->id, $anna));
        $this->dispatch(new MarkAllNotificationsRead($anna));

        self::assertSame($before, $this->auditRows());
    }

    private function dispatch(object $command): void
    {
        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);
        $bus->dispatch($command);
    }

    /**
     * @return list<UnreadNotification>
     */
    private function unread(string $userId): array
    {
        return (new UnreadNotificationsQuery($this->connection))->forUser($userId);
    }

    /**
     * @return list<string>
     */
    private function texts(string $userId): array
    {
        return array_map(static fn (UnreadNotification $notification): string => $notification->text, $this->unread($userId));
    }

    private function readAt(string $id): ?string
    {
        $readAt = $this->connection->fetchOne('SELECT read_at FROM admin_notifications WHERE id = :id', ['id' => $id]);

        return null === $readAt ? null : (string) $readAt;
    }

    private function auditRows(): int
    {
        return (int) $this->connection->fetchOne('SELECT count(*) FROM admin_audit_log');
    }
}
