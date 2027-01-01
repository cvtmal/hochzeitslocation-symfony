<?php

declare(strict_types=1);

namespace App\Tests\Application\Crm;

use App\Admin\ValueObject\AdminRole;
use App\Factory\AdminUserFactory;
use App\Factory\ContactFactory;
use App\Factory\DealFactory;
use App\Tests\Support\Admin\AdminSession;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;

/**
 * A renewal notice with SMTP down, the transport dead from the start as in `DealOfferDeliveryFailureTest`.
 */
final class RenewalNoticeDeliveryFailureTest extends WebTestCase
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

    public function test_a_failed_mail_writes_no_record_and_no_task_and_keeps_the_text(): void
    {
        $this->logInAs(AdminRole::Editor);
        AdminUserFactory::createOne(['role' => AdminRole::Admin]);
        $deal = DealFactory::new()->inStage('won')->create(['amountRappen' => 120000, 'contractEndOn' => new \DateTimeImmutable('today +45 days')]);
        ContactFactory::createOne(['company' => $deal->company()]);

        $form = $this->client->request('GET', '/admin/crm/deals/verlaengerungen?deal='.$deal->id())->filter('#renewal-notice-form')->form(['renewal_notice[body]' => 'Mein Text {contract.price}']);
        $crawler = $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertCount(1, $crawler->filter('dialog#renewal-notice[data-dialog-open]'));
        self::assertStringContainsString('Die E-Mail konnte nicht gesendet werden.', $crawler->filter('#renewal-notice-form')->text());
        self::assertSame('Mein Text {contract.price}', $crawler->filter('#renewal-notice-form textarea')->text());
        self::assertSame([0, 0], [
            (int) $this->connection->fetchOne('SELECT count(*) FROM crm_renewals WHERE deal_id = ?', [$deal->id()]),
            (int) $this->connection->fetchOne('SELECT count(*) FROM crm_tasks WHERE deal_id = ?', [$deal->id()]),
        ]);
        self::assertSame(
            ['failed'],
            $this->connection->fetchFirstColumn("SELECT a.payload->>'status' FROM crm_activities a JOIN crm_activity_deals ad ON ad.activity_id = a.id WHERE ad.deal_id = ?", [$deal->id()]),
        );
    }
}
