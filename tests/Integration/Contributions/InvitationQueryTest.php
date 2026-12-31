<?php

declare(strict_types=1);

namespace App\Tests\Integration\Contributions;

use App\Contributions\ReadModel\InvitationListQuery;
use App\Contributions\ReadModel\InvitationQuery;
use App\Contributions\ReadModel\InvitationRow;
use App\Contributions\ValueObject\InvitationKind;
use App\Contributions\ValueObject\InvitationState;
use App\Contributions\ValueObject\InvitationToken;
use App\Contributions\ValueObject\Profession;
use App\Factory\InvitationFactory;
use App\Factory\TopicFactory;
use App\Factory\VenueFactory;
use App\Shared\Uid\EntityId;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Admin\RollsBackDatabase;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;

final class InvitationQueryTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ImportsTownDataset;
    use RollsBackDatabase {
        setUp as private openTransaction;
    }

    private \DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->now = new \DateTimeImmutable('2027-01-01 10:00:00 UTC');
        self::mockTime($this->now);
        $this->openTransaction();
        $this->connection->executeStatement('DELETE FROM contribution_invitations');
    }

    public function test_by_token_finds_only_a_usable_invitation(): void
    {
        $token = InvitationToken::generate();
        $id = InvitationFactory::createOne(['token' => $token, 'kind' => InvitationKind::Guide])->id();
        $locked = InvitationFactory::new()->locked()->create()->token();
        $expired = InvitationFactory::new()->expired()->create()->token();

        $found = $this->invitations()->byToken($token, $this->now);
        self::assertNotNull($found);
        self::assertSame($id, $found->id);
        self::assertSame(InvitationKind::Guide, $found->kind);
        self::assertSame('Anna Muster', $found->name);
        self::assertSame(InvitationState::Open, $found->state);
        self::assertNull($found->profession);
        self::assertNull($found->venueId);
        self::assertNull($found->venueLabel);

        foreach ([$locked, $expired, InvitationToken::generate(), 'kurz', $token."\n"] as $unusable) {
            self::assertNull($this->invitations()->byToken($unusable, $this->now));
        }
        self::assertNull($this->invitations()->byToken($token, $this->now->modify('+60 days')), 'Expired to the second.');
    }

    public function test_by_token_reads_the_profession_and_the_venue(): void
    {
        $venue = VenueFactory::createOne();
        $homeless = VenueFactory::new()->withoutLocation()->create();

        $found = $this->invitations()->byToken(InvitationFactory::createOne(['venue' => $venue, 'profession' => Profession::DjMusic])->token(), $this->now);
        self::assertNotNull($found);
        self::assertSame(Profession::DjMusic, $found->profession);
        self::assertSame($venue->id(), $found->venueId);
        self::assertSame($venue->name().', '.$venue->town()?->name(), $found->venueLabel);

        $found = $this->invitations()->byToken(InvitationFactory::createOne(['venue' => $homeless])->token(), $this->now);
        self::assertSame($homeless->name(), $found?->venueLabel);
    }

    public function test_by_token_reads_the_topic_with_its_questions(): void
    {
        $topic = TopicFactory::createOne([
            'topic' => 'Regenplan',
            'workingTitle' => 'Regenplan: Was ein Profi rät',
            'questions' => ['Wann entscheidest du?', 'Was kostet ein Zelt?'],
        ]);

        $found = $this->invitations()->byToken(InvitationFactory::createOne(['kind' => InvitationKind::Guide, 'topic' => $topic])->token(), $this->now);
        self::assertNotNull($found);
        self::assertSame('Regenplan', $found->topic);
        self::assertSame('Regenplan: Was ein Profi rät', $found->workingTitle);
        self::assertSame(['Wann entscheidest du?', 'Was kostet ein Zelt?'], $found->questions);

        $found = $this->invitations()->byToken(InvitationFactory::createOne()->token(), $this->now);
        self::assertNotNull($found);
        self::assertNull($found->topic);
        self::assertNull($found->workingTitle);
        self::assertSame([], $found->questions);
    }

    public function test_by_id_reads_everything_the_screen_shows(): void
    {
        $venue = VenueFactory::createOne();
        $id = InvitationFactory::new()->started()->create([
            'venue' => $venue,
            'email' => 'anna@example.ch',
            'profession' => Profession::Officiant,
            'note' => 'Kennt das Haus.',
        ])->id();

        $detail = $this->invitations()->byId($id, $this->now);
        self::assertNotNull($detail);
        self::assertSame($venue->name(), $detail->venueName);
        self::assertSame('anna@example.ch', $detail->email);
        self::assertSame(Profession::Officiant, $detail->profession);
        self::assertSame('Kennt das Haus.', $detail->note);
        self::assertSame(InvitationState::Started, $detail->state);
        self::assertFalse($detail->locked);
        self::assertFalse($detail->expired);
        self::assertEquals($this->now->modify('+60 days'), $detail->expiresAt);
        self::assertEquals($this->now, $detail->lastActivityAt);
        self::assertEquals($this->now, $detail->createdAt);

        self::assertNull($this->invitations()->byId(EntityId::generate(), $this->now));
        self::assertNull($this->invitations()->byId('keine-id', $this->now));
    }

    public function test_venue_name(): void
    {
        $venue = VenueFactory::createOne();

        self::assertSame($venue->name(), $this->invitations()->venueName($venue->id()));
        self::assertNull($this->invitations()->venueName(EntityId::generate()));
        self::assertNull($this->invitations()->venueName('keine-id'));
    }

    public function test_the_list_is_newest_first_and_clamps_the_page(): void
    {
        InvitationFactory::createOne(['name' => 'Älteste', 'at' => $this->now->modify('-70 days')]);
        InvitationFactory::createMany(InvitationListQuery::PER_PAGE - 1, ['at' => $this->now->modify('-1 day')]);
        InvitationFactory::new()->locked()->create(['name' => 'Neueste']);

        $first = $this->list()->page(1, $this->now);
        self::assertSame(InvitationListQuery::PER_PAGE + 1, $first->total);
        self::assertSame(2, $first->lastPage);
        self::assertCount(InvitationListQuery::PER_PAGE, $first->rows);
        self::assertSame('Neueste', $first->rows[0]->name);
        self::assertTrue($first->rows[0]->locked);
        self::assertFalse($first->rows[0]->expired);

        $second = $this->list()->page(2, $this->now);
        self::assertSame(['Älteste'], array_map(static fn (InvitationRow $row): string => $row->name, $second->rows));
        self::assertTrue($second->rows[0]->expired);

        self::assertSame(2, $this->list()->page(\PHP_INT_MAX, $this->now)->page);
        self::assertSame(1, $this->list()->page(-3, $this->now)->page);
    }

    public function test_an_empty_list_has_one_page(): void
    {
        $page = $this->list()->page(1, $this->now);

        self::assertSame([], $page->rows);
        self::assertSame(1, $page->lastPage);
    }

    private function invitations(): InvitationQuery
    {
        return new InvitationQuery($this->connection);
    }

    private function list(): InvitationListQuery
    {
        return new InvitationListQuery($this->connection);
    }
}
