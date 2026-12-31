<?php

declare(strict_types=1);

namespace App\Tests\Unit\Contributions;

use App\Contributions\Entity\Topic;
use App\Contributions\ValueObject\InvitationState;
use App\Contributions\ValueObject\TopicState;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TopicTest extends TestCase
{
    /**
     * @return iterable<string, array{TopicState, InvitationState, TopicState}>
     */
    public static function followed_states(): iterable
    {
        yield 'invited' => [TopicState::Open, InvitationState::Open, TopicState::Requested];
        yield 'started' => [TopicState::Requested, InvitationState::Started, TopicState::InProgress];
        yield 'submitted' => [TopicState::InProgress, InvitationState::Submitted, TopicState::Submitted];
        yield 'submitted, skipping steps' => [TopicState::Open, InvitationState::Submitted, TopicState::Submitted];
        yield 'opened link of an open topic' => [TopicState::Open, InvitationState::Opened, TopicState::Open];
        yield 'opened link of a requested topic' => [TopicState::Requested, InvitationState::Opened, TopicState::Requested];
        yield 'second invitation while requested' => [TopicState::Requested, InvitationState::Open, TopicState::Requested];
        yield 'second invitation while in progress' => [TopicState::InProgress, InvitationState::Open, TopicState::InProgress];
        yield 'second invitation after submission' => [TopicState::Submitted, InvitationState::Open, TopicState::Submitted];
        yield 'second invitation after publication' => [TopicState::Published, InvitationState::Open, TopicState::Published];
        yield 'second person starts after submission' => [TopicState::Submitted, InvitationState::Started, TopicState::Submitted];
        yield 'submission after publication' => [TopicState::Published, InvitationState::Submitted, TopicState::Published];
    }

    #[DataProvider('followed_states')]
    public function test_the_state_follows_an_invitation_only_forward(TopicState $before, InvitationState $invitation, TopicState $after): void
    {
        $topic = self::topic();
        $topic->setState($before, self::at('2027-01-02'));

        $topic->follow($invitation, self::at('2027-01-03'));

        self::assertSame($after, $topic->state());
    }

    public function test_staff_set_any_state_also_backwards(): void
    {
        $topic = self::topic();
        self::assertSame(TopicState::Open, $topic->state());

        $topic->setState(TopicState::Published, self::at('2027-01-02'));
        self::assertSame(TopicState::Published, $topic->state());

        $topic->setState(TopicState::Open, self::at('2027-01-03'));
        self::assertSame(TopicState::Open, $topic->state());
    }

    private static function topic(): Topic
    {
        return Topic::create(
            '0194a000-0000-7000-8000-000000000001',
            'Hochzeitstorte',
            null,
            700,
            'Konditorin',
            'Hochzeitstorte: Was eine Konditorin rät',
            ['Was kostet sie?'],
            self::at('2027-01-01'),
        );
    }

    private static function at(string $day): \DateTimeImmutable
    {
        return new \DateTimeImmutable($day.' 10:00:00 UTC');
    }
}
