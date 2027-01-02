<?php

declare(strict_types=1);

namespace App\Tests\Integration\Crm;

use App\Admin\Entity\AdminUser;
use App\Admin\ValueObject\AdminRole;
use App\Crm\Command\ConfirmDealOffer;
use App\Crm\Command\WinDeal;
use App\Crm\Entity\ActivityType;
use App\Crm\Entity\Deal;
use App\Crm\Entity\DealOffer;
use App\Crm\Exception\OfferNotValid;
use App\Crm\ValueObject\OfferConfirmationNotice;
use App\Factory\AdminUserFactory;
use App\Factory\CompanyFactory;
use App\Factory\DealFactory;
use App\Factory\DealOfferFactory;
use App\Factory\VenueFactory;
use App\Shared\Uid\EntityId;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Venues\ValueObject\Package;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;

/**
 * R-120 and R-121 through command.bus: a confirmed offer wins its deal once, keeps the venue's answers, and reaches the
 * sales person as a task and a notification; a dead offer changes nothing.
 */
final class ConfirmDealOfferTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use DispatchesCrmCommands;
    use Factories;
    use RollsBackDatabase;

    // 2027 in Zurich, still 2026 in UTC.
    private const string NOW = '2026-12-31 23:30:00 UTC';
    private const string SENT = '2026-12-20 10:00:00 UTC';

    /**
     * @return iterable<string, array{string}>
     */
    public static function phases(): iterable
    {
        yield 'offer' => ['offer'];
        yield 'contacted' => ['contacted'];
    }

    #[DataProvider('phases')]
    public function test_a_confirmed_offer_wins_the_deal_and_tells_sales(string $phase): void
    {
        $admin = $this->admin();
        $sales = AdminUserFactory::createOne();
        $venue = VenueFactory::new()->withoutLocation(null)->create();
        $deal = DealFactory::new()->inStage($phase)->create([
            'company' => CompanyFactory::new()->withVenue($venue)->create(['name' => 'Hotel Seeblick']),
            'venue' => $venue,
            'owner' => $sales,
            'package' => Package::Standard,
            'amountRappen' => 90000,
        ]);
        $offer = $this->offerOf($deal);
        self::mockTime(self::NOW);

        // Not in the order of the fields: the entry's is theirs.
        $notice = $this->dispatch(new ConfirmDealOffer($offer->id(), ['remark' => "Bitte per Post.\nDanke!", 'invoice_company' => 'Seeblick AG']));

        self::assertEquals(new OfferConfirmationNotice($deal->id(), 'Hotel Seeblick', [$sales->email()]), $notice);
        self::assertSame(
            ['stage_code' => 'won', 'package' => 'premium', 'amount_rappen' => 240000],
            $this->connection->fetchAssociative('SELECT stage_code, package, amount_rappen FROM crm_deals WHERE id = ?', [$deal->id()]),
        );
        self::assertEquals(['invoice_company' => 'Seeblick AG', 'remark' => "Bitte per Post.\nDanke!"], $this->answers($offer));
        self::assertSame('2026-12-31 23:30', $this->connection->fetchOne("SELECT to_char(confirmed_at AT TIME ZONE 'UTC', 'YYYY-MM-DD HH24:MI') FROM crm_deal_offers WHERE id = ?", [$offer->id()]));
        self::assertSame(
            [[
                'actor_id' => null,
                'title' => null,
                'body' => "Premium, CHF 2'400 zzgl. MwSt.\nFirma: Seeblick AG\nBemerkung: Bitte per Post.\nDanke!",
                'deal_id' => $deal->id(),
                'company_id' => $deal->company()->id(),
            ]],
            $this->connection->fetchAllAssociative('SELECT a.actor_id, a.title, a.body, d.deal_id, c.company_id FROM crm_activities a JOIN crm_activity_deals d ON d.activity_id = a.id JOIN crm_activity_companies c ON c.activity_id = a.id WHERE a.type_code = ?', [ActivityType::OFFER_CONFIRMED]),
        );
        self::assertSame(1, $this->rows('SELECT count(*) FROM crm_activities WHERE type_code = ? AND actor_id IS NULL', ActivityType::DEAL_STAGE_CHANGED));
        self::assertSame(
            [
                ['title' => 'Angebot bestätigt', 'kind' => null, 'due_on' => '2027-01-01', 'assignee_id' => $sales->id(), 'created_by_id' => null, 'deal_id' => $deal->id()],
                ['title' => 'Rechnung stellen', 'kind' => 'invoice', 'due_on' => '2027-01-01', 'assignee_id' => $admin->id(), 'created_by_id' => null, 'deal_id' => $deal->id()],
            ],
            $this->connection->fetchAllAssociative('SELECT title, kind, due_on, assignee_id, created_by_id, deal_id FROM crm_tasks ORDER BY title'),
        );
        self::assertSame(
            [['user_id' => $sales->id(), 'text' => 'Hotel Seeblick hat das Angebot bestätigt.', 'path' => '/admin/crm/deals/'.$deal->id(), 'read_at' => null]],
            $this->connection->fetchAllAssociative('SELECT user_id, text, path, read_at FROM admin_notifications'),
        );
        self::assertSame('free', $this->connection->fetchOne('SELECT package FROM venues WHERE id = ?', [$venue->id()]));
        self::assertSame(
            [['command' => WinDeal::class, 'actor_type' => 'console', 'actor_id' => null]],
            $this->connection->fetchAllAssociative('SELECT command, actor_type, actor_id FROM admin_audit_log'),
        );
    }

    public function test_an_offer_is_confirmed_without_any_answer(): void
    {
        $this->admin();
        $offer = $this->offerOf(DealFactory::new()->inStage('offer')->create());
        self::mockTime(self::NOW);

        $this->dispatch(new ConfirmDealOffer($offer->id(), []));

        self::assertSame('{}', $this->connection->fetchOne('SELECT confirmation::text FROM crm_deal_offers WHERE id = ? AND confirmed_at IS NOT NULL', [$offer->id()]));
        self::assertSame("Premium, CHF 2'400 zzgl. MwSt.", $this->connection->fetchOne('SELECT body FROM crm_activities WHERE type_code = ?', [ActivityType::OFFER_CONFIRMED]));
    }

    public function test_a_second_confirmation_changes_nothing(): void
    {
        $this->admin();
        $offer = $this->offerOf(DealFactory::new()->inStage('offer')->create());
        self::mockTime(self::NOW);
        self::assertInstanceOf(OfferConfirmationNotice::class, $this->dispatch(new ConfirmDealOffer($offer->id(), ['remark' => 'Erste'])));
        $written = $this->written();
        $this->em->clear();

        self::assertNull($this->dispatch(new ConfirmDealOffer($offer->id(), ['remark' => 'Zweite'])));

        self::assertSame($written, $this->written());
        self::assertSame(['remark' => 'Erste'], $this->answers($offer));
    }

    public function test_a_deal_won_by_hand_keeps_its_price_and_its_one_invoice_task(): void
    {
        $admin = $this->admin();
        $deal = DealFactory::new()->inStage('offer')->create(['owner' => $admin]);
        $offer = $this->offerOf($deal);
        self::mockTime(self::NOW);
        $this->dispatch(new WinDeal($deal->id(), Package::Standard, 100000, 'offer', $admin->id()));
        $audited = $this->rows('SELECT count(*) FROM admin_audit_log');

        $this->dispatch(new ConfirmDealOffer($offer->id(), []));

        self::assertSame(
            ['stage_code' => 'won', 'package' => 'standard', 'amount_rappen' => 100000],
            $this->connection->fetchAssociative('SELECT stage_code, package, amount_rappen FROM crm_deals WHERE id = ?', [$deal->id()]),
        );
        self::assertSame(['Angebot bestätigt', 'Rechnung stellen'], $this->connection->fetchFirstColumn('SELECT title FROM crm_tasks ORDER BY title'));
        self::assertSame(1, $this->rows('SELECT count(*) FROM crm_activities WHERE type_code = ?', ActivityType::OFFER_CONFIRMED));
        self::assertSame(1, $this->rows('SELECT count(*) FROM admin_notifications'));
        self::assertSame($audited, $this->rows('SELECT count(*) FROM admin_audit_log'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function deadOffers(): iterable
    {
        foreach (['replaced', 'expired', 'lost', 'unknown'] as $case) {
            yield $case => [$case];
        }
    }

    #[DataProvider('deadOffers')]
    public function test_a_dead_offer_is_refused(string $case): void
    {
        $this->admin();
        $deal = DealFactory::new()->inStage('lost' === $case ? 'lost' : 'offer')->create();
        $offer = $this->offerOf($deal, 'replaced' === $case);
        // An offer works up to, and not on, the second it expires.
        self::mockTime('expired' === $case ? $offer->expiresAt() : self::NOW);
        $written = $this->written();

        $this->failure(new ConfirmDealOffer('unknown' === $case ? EntityId::generate() : $offer->id(), ['remark' => 'Ja']), OfferNotValid::class);

        self::assertSame($written, $this->written());
        self::assertSame(0, $this->rows('SELECT count(*) FROM crm_deal_offers WHERE confirmed_at IS NOT NULL'));
        self::assertSame(1, $this->rows('SELECT count(*) FROM crm_deals WHERE stage_code = ?', 'lost' === $case ? 'lost' : 'offer'));
    }

    public function test_a_deactivated_owner_passes_it_to_the_owner_of_the_location(): void
    {
        $this->admin();
        $gone = AdminUserFactory::createOne();
        $gone->deactivate();
        $this->em->flush();
        $colleague = AdminUserFactory::createOne();

        $this->assertTold($colleague, DealFactory::new()->inStage('offer')->create(['owner' => $gone, 'company' => CompanyFactory::createOne(['owner' => $colleague])]));
    }

    public function test_without_an_owner_everybody_active_is_told_and_has_the_tasks(): void
    {
        $first = $this->admin();
        $second = AdminUserFactory::createOne();
        $gone = AdminUserFactory::createOne();
        $gone->deactivate();
        $this->em->flush();
        $deal = DealFactory::new()->inStage('offer')->create(['company' => CompanyFactory::createOne(['name' => 'Hotel Seeblick', 'owner' => $second])]);
        $offer = DealOfferFactory::createOne(['deal' => $deal, 'sentBy' => $first, 'sentAt' => new \DateTimeImmutable(self::SENT)]);
        self::mockTime(self::NOW);

        $notice = $this->dispatch(new ConfirmDealOffer($offer->id(), []));

        self::assertInstanceOf(OfferConfirmationNotice::class, $notice);
        self::assertEqualsCanonicalizing([$first->email(), $second->email()], $notice->emails);
        self::assertSame(
            ['Angebot bestätigt' => null, 'Rechnung stellen' => null],
            $this->connection->fetchAllKeyValue('SELECT title, assignee_id FROM crm_tasks ORDER BY title'),
        );
        $told = $this->connection->fetchAllKeyValue('SELECT user_id, text || path FROM admin_notifications');
        $line = 'Hotel Seeblick hat das Angebot bestätigt./admin/crm/deals/'.$deal->id();
        self::assertEqualsCanonicalizing([$first->id(), $second->id()], array_keys($told));
        self::assertSame([$line, $line], array_values($told));
    }

    private function assertTold(AdminUser $expected, Deal $deal): void
    {
        $offer = $this->offerOf($deal);
        self::mockTime(self::NOW);

        $notice = $this->dispatch(new ConfirmDealOffer($offer->id(), []));

        self::assertInstanceOf(OfferConfirmationNotice::class, $notice);
        self::assertSame([$expected->email()], $notice->emails);
        self::assertSame([$expected->id()], $this->connection->fetchFirstColumn('SELECT assignee_id FROM crm_tasks WHERE kind IS NULL'));
        self::assertSame([$expected->id()], $this->connection->fetchFirstColumn('SELECT user_id FROM admin_notifications'));
    }

    private function admin(): AdminUser
    {
        return AdminUserFactory::createOne(['role' => AdminRole::Admin]);
    }

    private function offerOf(Deal $deal, bool $replaced = false): DealOffer
    {
        $offer = DealOfferFactory::new(['deal' => $deal, 'package' => Package::Premium, 'amountRappen' => 240000, 'sentAt' => new \DateTimeImmutable(self::SENT)]);

        return ($replaced ? $offer->replaced() : $offer)->create();
    }

    /**
     * @return array<mixed>
     */
    private function answers(DealOffer $offer): array
    {
        $answers = json_decode((string) $this->connection->fetchOne('SELECT confirmation FROM crm_deal_offers WHERE id = ?', [$offer->id()]), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($answers);

        return $answers;
    }

    /**
     * @return list<int>
     */
    private function written(): array
    {
        return array_map(fn (string $table): int => $this->rows('SELECT count(*) FROM '.$table), ['crm_activities', 'crm_tasks', 'admin_notifications', 'admin_audit_log']);
    }
}
