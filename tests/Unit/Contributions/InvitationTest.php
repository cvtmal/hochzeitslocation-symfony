<?php

declare(strict_types=1);

namespace App\Tests\Unit\Contributions;

use App\Contributions\Entity\Invitation;
use App\Contributions\ValueObject\InvitationKind;
use App\Contributions\ValueObject\InvitationState;
use App\Contributions\ValueObject\InvitationToken;
use PHPUnit\Framework\TestCase;

final class InvitationTest extends TestCase
{
    public function test_a_new_invitation_is_open_and_valid_for_60_days(): void
    {
        $invitation = self::invitation();

        self::assertSame(InvitationState::Open, $invitation->state());
        self::assertEquals(new \DateTimeImmutable('2027-03-02 10:00:00 UTC'), $invitation->expiresAt());
        self::assertNull($invitation->lastActivityAt());
    }

    public function test_the_state_only_moves_forward(): void
    {
        $invitation = self::invitation();
        $first = self::at('2027-01-02');
        $second = self::at('2027-01-03');
        $third = self::at('2027-01-04');

        self::assertTrue($invitation->open($first));
        self::assertSame(InvitationState::Opened, $invitation->state());
        self::assertFalse($invitation->open($second));
        self::assertSame($first, $invitation->lastActivityAt());

        self::assertTrue($invitation->start($second));
        self::assertSame(InvitationState::Started, $invitation->state());
        self::assertFalse($invitation->start($third));
        self::assertFalse($invitation->open($third));
        self::assertSame($second, $invitation->lastActivityAt());

        self::assertTrue($invitation->submit($third));
        self::assertSame(InvitationState::Submitted, $invitation->state());
        self::assertFalse($invitation->submit(self::at('2027-01-05')));
        self::assertFalse($invitation->start(self::at('2027-01-05')));
        self::assertSame($third, $invitation->lastActivityAt());
    }

    public function test_an_activity_moves_only_the_time(): void
    {
        $invitation = self::invitation();
        $invitation->start(self::at('2027-01-02'));
        $expiresAt = $invitation->expiresAt();
        $invitation->recordActivity(self::at('2027-01-03'));

        self::assertSame(InvitationState::Started, $invitation->state());
        self::assertEquals(self::at('2027-01-03'), $invitation->lastActivityAt());
        self::assertSame($expiresAt, $invitation->expiresAt());
    }

    public function test_a_state_can_be_skipped(): void
    {
        $started = self::invitation();
        self::assertTrue($started->start(self::at('2027-01-02')));

        $submitted = self::invitation();
        self::assertTrue($submitted->submit(self::at('2027-01-02')));
    }

    public function test_extending_counts_from_now_and_is_no_activity(): void
    {
        $invitation = self::invitation();
        $invitation->extend(self::at('2027-02-01'));

        self::assertEquals(self::at('2027-04-02'), $invitation->expiresAt());
        self::assertNull($invitation->lastActivityAt());
    }

    public function test_is_usable_until_it_expires(): void
    {
        $invitation = self::invitation();

        self::assertTrue($invitation->isUsable($invitation->expiresAt()->modify('-1 second')));
        self::assertFalse($invitation->isUsable($invitation->expiresAt()));
    }

    public function test_a_locked_invitation_is_not_usable(): void
    {
        $invitation = self::invitation();
        $invitation->lock(self::at('2027-01-02'));

        self::assertFalse($invitation->isUsable(self::at('2027-01-02')));
        self::assertNull($invitation->lastActivityAt());

        $invitation->extend(self::at('2027-01-03'));
        self::assertFalse($invitation->isUsable(self::at('2027-01-03')), 'Extending does not unlock.');
    }

    private static function invitation(): Invitation
    {
        return Invitation::create(
            '0194a000-0000-7000-8000-000000000001',
            InvitationKind::ExpertReport,
            InvitationToken::generate(),
            'Anna Muster',
            null,
            null,
            null,
            null,
            null,
            self::at('2027-01-01'),
        );
    }

    private static function at(string $day): \DateTimeImmutable
    {
        return new \DateTimeImmutable($day.' 10:00:00 UTC');
    }
}
