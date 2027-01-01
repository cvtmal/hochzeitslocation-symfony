<?php

declare(strict_types=1);

namespace App\Tests\Integration\Crm;

use App\Crm\Command\SendDealOffer;
use App\Crm\Entity\Contact;
use App\Crm\Entity\Deal;
use App\Crm\Exception\ContactOfAnotherCompany;
use App\Crm\Exception\DealOfferIncomplete;
use App\Crm\Exception\NoEmailAddress;
use App\Crm\Exception\OfferForLostDeal;
use App\Crm\Exception\OfferLinkMissing;
use App\Crm\Exception\StaleProperty;
use App\Crm\ValueObject\EmailStatus;
use App\Crm\ValueObject\OfferGap;
use App\Factory\AdminUserFactory;
use App\Factory\ContactFactory;
use App\Factory\DealFactory;
use App\Factory\DealOfferFactory;
use App\Shared\Uid\EntityId;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Venues\ValueObject\Package;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Mime\Email;
use Zenstruck\Foundry\Test\Factories;

/**
 * `SendDealOffer` through the real bus and mailer. A mail that fails is in `DealOfferDeliveryFailureTest`, which needs a
 * dead transport from the start.
 */
final class SendDealOfferTest extends KernelTestCase
{
    use DispatchesCrmCommands;
    use Factories;
    use RollsBackDatabase;

    private const string BODY = "Guten Tag {contact.first_name}\n\n[Angebot ansehen]({offer.link})\n\nOder: {offer.link}";

    public function test_the_first_offer_is_stored_mailed_and_moves_the_deal(): void
    {
        $deal = $this->deal();
        $contact = $this->contact($deal);
        $command = $this->command($deal, $contact);

        self::assertSame(EmailStatus::Sent, $this->dispatch($command));

        $row = $this->connection->fetchAssociative('SELECT id, token, package, amount_rappen, recipient_name, recipient_email, sent_by_id, replaced_at, confirmed_at, (expires_at::date - sent_at::date) AS days FROM crm_deal_offers WHERE deal_id = ?', [$deal->id()]);
        self::assertIsArray($row);
        $token = (string) $row['token'];
        unset($row['token']);
        self::assertSame([
            'id' => $command->id,
            'package' => 'premium',
            'amount_rappen' => 120000,
            'recipient_name' => 'Laura Meier',
            'recipient_email' => 'laura@seeblick.example',
            'sent_by_id' => $command->actingUserId,
            'replaced_at' => null,
            'confirmed_at' => null,
            'days' => 180,
        ], $row);
        self::assertSame('offer', $this->stageOf($deal));
        self::assertSame(['deal_stage_changed', 'email_sent'], $this->entriesOf($deal));
        self::assertSame(
            [['command' => SendDealOffer::class, 'changes' => ['package' => 'premium', 'amount_rappen' => 120000]]],
            $this->auditRows('deal', $deal->id()),
        );

        $mail = $this->mail();
        self::assertSame('Angebot für Laura', $mail->getSubject());
        self::assertSame('laura@seeblick.example', $this->connection->fetchOne("SELECT payload->>'to' FROM crm_activities WHERE type_code = 'email_sent'"), 'The test override takes the mail itself.');
        $html = (string) $mail->getHtmlBody();
        self::assertStringContainsString('Guten Tag Laura', $html);
        self::assertStringNotContainsString('{offer.', $html);
        self::assertStringNotContainsString('{contact.', $html);
        self::assertSame(2, preg_match_all('~<a [^>]*href="https?://[^"/]+/angebot/'.preg_quote($token, '~').'"~', $html), 'The link works bare and with a text.');
    }

    /**
     * Each send draws a token of its own, so several sends make sure that `_` and `-` come up.
     */
    public function test_the_next_offer_replaces_the_open_one_and_every_link_survives_markdown(): void
    {
        $deal = $this->deal('offer');
        $contact = $this->contact($deal);

        for ($sent = 1; $sent <= 6; ++$sent) {
            $this->dispatch($this->command($deal, $contact));
            self::assertSame(1, $this->rows('SELECT count(*) FROM crm_deal_offers WHERE deal_id = ? AND replaced_at IS NULL', $deal->id()));
            self::assertSame($sent, $this->rows('SELECT count(*) FROM crm_deal_offers WHERE deal_id = ?', $deal->id()));
            $token = (string) $this->connection->fetchOne('SELECT token FROM crm_deal_offers WHERE deal_id = ? AND replaced_at IS NULL', [$deal->id()]);
            self::assertSame(2, substr_count((string) $this->mail($sent - 1)->getHtmlBody(), '/angebot/'.$token.'"'), $token);
        }
        self::assertSame(array_fill(0, 6, 'email_sent'), $this->entriesOf($deal), 'A deal that is there already writes no move.');
    }

    public function test_a_contacted_deal_moves_and_a_won_one_stays(): void
    {
        $contacted = $this->deal('contacted');
        $won = $this->deal('won');

        $this->dispatch($this->command($contacted, $this->contact($contacted)));
        $this->dispatch($this->command($won, $this->contact($won, 'won@seeblick.example')));

        self::assertSame('offer', $this->stageOf($contacted));
        self::assertSame('won', $this->stageOf($won));
        self::assertSame(1, $this->rows('SELECT count(*) FROM crm_deal_offers WHERE deal_id = ?', $won->id()));
    }

    public function test_a_lost_deal_gets_no_offer(): void
    {
        $deal = $this->deal('lost');

        $this->failure($this->command($deal, $this->contact($deal)), OfferForLostDeal::class);

        $this->assertNothingHappened($deal);
    }

    /**
     * @return iterable<string, array{Package|null, int|null, list<OfferGap>}>
     */
    public static function gaps(): iterable
    {
        yield 'no package' => [null, 120000, [OfferGap::Package]];
        yield 'no price' => [Package::Premium, null, [OfferGap::Price]];
        yield 'neither' => [null, null, [OfferGap::Package, OfferGap::Price]];
    }

    /**
     * @param list<OfferGap> $gaps
     */
    #[DataProvider('gaps')]
    public function test_a_deal_with_gaps_is_refused(?Package $package, ?int $amount, array $gaps): void
    {
        $deal = $this->deal(package: $package, amount: $amount);

        $refusal = $this->failure($this->command($deal, $this->contact($deal)), DealOfferIncomplete::class);

        self::assertSame($gaps, $refusal->gaps);
        $this->assertNothingHappened($deal);
    }

    public function test_the_recipient_is_a_contact_of_the_location_with_an_address(): void
    {
        $deal = $this->deal();

        $this->failure($this->command($deal, ContactFactory::createOne()), ContactOfAnotherCompany::class);
        $this->failure($this->command($deal, $this->contact($deal, null)), NoEmailAddress::class);

        $this->assertNothingHappened($deal);
    }

    /**
     * @return iterable<string, array{Package|null, int|null, string}>
     */
    public static function staleValues(): iterable
    {
        yield 'another package' => [Package::Standard, 120000, 'package'];
        yield 'another price' => [Package::Premium, 99000, 'amount'];
        yield 'an unreadable package' => [null, 120000, 'package'];
        yield 'an unreadable price' => [Package::Premium, null, 'amount'];
    }

    #[DataProvider('staleValues')]
    public function test_a_text_filled_with_old_values_is_stale(?Package $package, ?int $amount, string $field): void
    {
        $deal = $this->deal();

        $refusal = $this->failure($this->command($deal, $this->contact($deal), package: $package, amount: $amount), StaleProperty::class);

        self::assertSame($field, $refusal->field);
        $this->assertNothingHappened($deal);
    }

    public function test_a_text_without_the_link_is_refused(): void
    {
        $deal = $this->deal();

        $this->failure($this->command($deal, $this->contact($deal), body: 'Guten Tag'), OfferLinkMissing::class);

        $this->assertNothingHappened($deal);
    }

    public function test_a_refusal_leaves_the_earlier_offer_open(): void
    {
        $deal = $this->deal();
        DealOfferFactory::createOne(['deal' => $deal]);

        $this->failure($this->command($deal, $this->contact($deal), body: 'Guten Tag'), OfferLinkMissing::class);

        self::assertSame(1, $this->rows('SELECT count(*) FROM crm_deal_offers WHERE deal_id = ? AND replaced_at IS NULL', $deal->id()));
    }

    private function deal(?string $stage = null, ?Package $package = Package::Premium, ?int $amount = 120000): Deal
    {
        $factory = DealFactory::new()->afterInstantiate(static function (Deal $deal) use ($package, $amount): void {
            $deal->changePackage($package);
            $deal->changeAmount($amount);
        });

        return (null === $stage ? $factory : $factory->inStage($stage))->create();
    }

    private function contact(Deal $deal, ?string $email = 'laura@seeblick.example'): Contact
    {
        return ContactFactory::createOne(['company' => $deal->company(), 'firstName' => 'Laura', 'lastName' => 'Meier', 'email' => $email]);
    }

    private function command(Deal $deal, Contact $contact, string $body = self::BODY, ?Package $package = Package::Premium, ?int $amount = 120000): SendDealOffer
    {
        return new SendDealOffer(EntityId::generate(), $deal->id(), $contact->id(), 'Angebot für {contact.first_name}', $body, $package, $amount, AdminUserFactory::createOne()->id());
    }

    private function mail(int $index = 0): Email
    {
        $mail = self::getMailerMessage($index);
        self::assertInstanceOf(Email::class, $mail);

        return $mail;
    }

    private function stageOf(Deal $deal): string
    {
        return (string) $this->connection->fetchOne('SELECT stage_code FROM crm_deals WHERE id = ?', [$deal->id()]);
    }

    /**
     * @return list<string>
     */
    private function entriesOf(Deal $deal): array
    {
        return array_map(strval(...), $this->connection->fetchFirstColumn('SELECT a.type_code FROM crm_activities a JOIN crm_activity_deals ad ON ad.activity_id = a.id WHERE ad.deal_id = ? ORDER BY a.type_code', [$deal->id()]));
    }

    private function assertNothingHappened(Deal $deal): void
    {
        self::assertSame(0, $this->rows('SELECT count(*) FROM crm_deal_offers WHERE deal_id = ?', $deal->id()));
        self::assertSame([], $this->entriesOf($deal));
        self::assertEmailCount(0);
    }
}
