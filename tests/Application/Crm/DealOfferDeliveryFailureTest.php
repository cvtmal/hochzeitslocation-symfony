<?php

declare(strict_types=1);

namespace App\Tests\Application\Crm;

use App\Admin\ValueObject\AdminRole;
use App\Crm\Entity\Deal;
use App\Factory\ContactFactory;
use App\Factory\DealFactory;
use App\Factory\DealOfferFactory;
use App\Tests\Support\Admin\AdminSession;
use App\Venues\ValueObject\Package;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;

/**
 * An offer with SMTP down (D2), the transport dead from the start as in `EmailApiDeliveryFailureTest`.
 */
final class DealOfferDeliveryFailureTest extends WebTestCase
{
    use AdminSession {
        setUp as private startSession;
        tearDown as private endSession;
    }
    use Factories;

    private mixed $serverDsn;
    private mixed $envDsn;

    protected function setUp(): void
    {
        $this->serverDsn = $_SERVER['MAILER_DSN'] ?? null;
        $this->envDsn = $_ENV['MAILER_DSN'] ?? null;
        $_SERVER['MAILER_DSN'] = $_ENV['MAILER_DSN'] = 'smtp://127.0.0.1:1';

        $this->startSession();
    }

    protected function tearDown(): void
    {
        $this->endSession();

        $_SERVER['MAILER_DSN'] = $this->serverDsn;
        $_ENV['MAILER_DSN'] = $this->envDsn;
    }

    public function test_a_failed_mail_changes_only_the_timeline_and_keeps_the_text(): void
    {
        $this->logInAs(AdminRole::Editor);
        $deal = DealFactory::new()->afterInstantiate(static function (Deal $deal): void {
            $deal->changePackage(Package::Premium);
            $deal->changeAmount(120000);
        })->create();
        ContactFactory::createOne(['company' => $deal->company()]);
        $earlier = DealOfferFactory::createOne(['deal' => $deal])->id();

        $form = $this->client->request('GET', '/admin/crm/deals/'.$deal->id())->filter('#deal-offer-form')->form(['deal_offer[body]' => 'Mein Text {offer.link}']);
        $crawler = $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertCount(1, $crawler->filter('dialog#deal-offer[data-dialog-open]'));
        self::assertStringContainsString('Die E-Mail konnte nicht gesendet werden.', $crawler->filter('#deal-offer-form')->text());
        self::assertSame('Mein Text {offer.link}', $crawler->filter('#deal-offer-form textarea')->text());
        self::assertSame(
            [['id' => $earlier, 'replaced_at' => null]],
            $this->connection->fetchAllAssociative('SELECT id, replaced_at FROM crm_deal_offers WHERE deal_id = ?', [$deal->id()]),
        );
        self::assertSame('new', $this->connection->fetchOne('SELECT stage_code FROM crm_deals WHERE id = ?', [$deal->id()]));
        self::assertSame(
            ['failed'],
            $this->connection->fetchFirstColumn("SELECT a.payload->>'status' FROM crm_activities a JOIN crm_activity_deals ad ON ad.activity_id = a.id WHERE ad.deal_id = ?", [$deal->id()]),
        );
    }
}
