<?php

declare(strict_types=1);

namespace App\Tests\Application\Crm;

use App\Admin\Entity\AdminUser;
use App\Admin\ValueObject\AdminRole;
use App\Crm\Entity\Deal;
use App\Crm\ValueObject\TaskKind;
use App\Factory\BillingInvoiceFactory;
use App\Factory\DealFactory;
use App\Factory\TaskFactory;
use App\Tests\Support\Admin\AdminSession;
use App\Venues\ValueObject\Package;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;

/**
 * The way from the tasks "Rechnung stellen" (S39) and "Rechnung für Verlängerung" (S41) to the prefilled invoice form of
 * their deal, or to the draft that is already there (#131), for admins only (S33).
 */
final class InvoiceTaskLinkTest extends WebTestCase
{
    use AdminSession;
    use Factories;

    private const string TASKS = '/admin/crm/aufgaben';
    private const string NEW_INVOICE = '/admin/rechnungen/neu?deal=';
    private const string TITLE = 'Rechnung stellen: Seeblick';

    /**
     * @return iterable<string, array{string}>
     */
    public static function pagesWithTheTask(): iterable
    {
        yield 'task list' => [self::TASKS];
        yield 'deal' => ['/admin/crm/deals/{deal}'];
        yield 'location' => ['/admin/crm/locations/{company}'];
        yield 'dashboard' => ['/admin'];
    }

    #[DataProvider('pagesWithTheTask')]
    public function test_an_admin_opens_the_invoice_form_from_the_task(string $page): void
    {
        ['user' => $admin] = $this->logInAs();
        $deal = $this->dealWithInvoiceTask($admin);

        $link = $this->open($page, $deal)->filter('.crm-task a[href="'.self::NEW_INVOICE.$deal->id().'"]');

        self::assertGreaterThan(0, $link->count());
        self::assertSame('Rechnung erstellen', $link->first()->text());

        if (self::TASKS === $page) {
            $form = $this->client->click($link->first()->link());
            self::assertResponseIsSuccessful();
            self::assertSame('Paket Premium', $form->filter('#invoice_title')->attr('value'));
        }
    }

    #[DataProvider('pagesWithTheTask')]
    public function test_a_mitarbeiter_sees_the_task_without_the_link(string $page): void
    {
        ['user' => $editor] = $this->logInAs(AdminRole::Editor);
        $deal = $this->dealWithInvoiceTask($editor);

        $crawler = $this->open($page, $deal);

        self::assertContains(self::TITLE, $crawler->filter('.crm-task__title')->each(static fn (Crawler $title): string => $title->text()));
        self::assertCount(0, $crawler->filter('a[href*="/admin/rechnungen"]'));

        $this->client->request('GET', self::NEW_INVOICE.$deal->id());
        self::assertResponseStatusCodeSame(403);
    }

    #[DataProvider('pagesWithTheTask')]
    public function test_an_admin_opens_the_draft_that_is_already_there(string $page): void
    {
        ['user' => $admin] = $this->logInAs();
        $deal = $this->dealWithInvoiceTask($admin);
        BillingInvoiceFactory::createOne(['dealId' => $deal->id(), 'issuedOn' => new \DateTimeImmutable('-2 days')]);
        $newest = BillingInvoiceFactory::createOne(['dealId' => $deal->id()]);

        $links = $this->open($page, $deal)->filter('.crm-task a[href*="/admin/rechnungen"]');

        self::assertSame(['/admin/rechnungen/'.$newest->id()], array_values(array_unique($links->extract(['href']))));
        self::assertSame('Rechnungsentwurf öffnen', $links->first()->text());

        if (self::TASKS === $page) {
            $this->client->click($links->first()->link());
            self::assertResponseIsSuccessful();
        }
    }

    #[DataProvider('pagesWithTheTask')]
    public function test_a_mitarbeiter_sees_no_link_to_the_draft(string $page): void
    {
        ['user' => $editor] = $this->logInAs(AdminRole::Editor);
        $deal = $this->dealWithInvoiceTask($editor);
        BillingInvoiceFactory::createOne(['dealId' => $deal->id()]);

        self::assertCount(0, $this->open($page, $deal)->filter('a[href*="/admin/rechnungen"]'));
    }

    /**
     * @return iterable<string, array{AdminRole, int}>
     */
    public static function rolesAtARenewalTask(): iterable
    {
        yield 'admin' => [AdminRole::Admin, 1];
        yield 'mitarbeiter' => [AdminRole::Editor, 0];
    }

    #[DataProvider('rolesAtARenewalTask')]
    public function test_an_open_renewal_task_has_the_link_for_an_admin(AdminRole $role, int $links): void
    {
        ['user' => $user] = $this->logInAs($role);
        $deal = $this->dealWithInvoiceTask($user, TaskKind::RenewalInvoice);

        $crawler = $this->open(self::TASKS, $deal);

        self::assertSame([self::TITLE], $crawler->filter('.crm-task__title')->each(static fn (Crawler $title): string => $title->text()));
        self::assertCount($links, $crawler->filter('.crm-task a[href="'.self::NEW_INVOICE.$deal->id().'"]'));
    }

    /**
     * @return iterable<string, array{?TaskKind, bool}>
     */
    public static function tasksWithoutTheLink(): iterable
    {
        yield 'done' => [TaskKind::Invoice, true];
        yield 'renewal invoice, done' => [TaskKind::RenewalInvoice, true];
        yield 'downgrade' => [TaskKind::Downgrade, false];
        yield 'no kind' => [null, false];
    }

    #[DataProvider('tasksWithoutTheLink')]
    public function test_only_an_open_invoice_task_has_the_link(?TaskKind $kind, bool $done): void
    {
        ['user' => $admin] = $this->logInAs();
        $factory = TaskFactory::new(['title' => self::TITLE, 'assignee' => $admin, 'deal' => DealFactory::createOne(), 'kind' => $kind]);
        ($done ? $factory->done(new \DateTimeImmutable()) : $factory)->create();

        $crawler = $this->client->request('GET', self::TASKS.'?view=alle');

        self::assertSame([self::TITLE], $crawler->filter('.crm-task__title')->each(static fn (Crawler $title): string => $title->text()));
        self::assertCount(0, $crawler->filter('.crm-task a[href*="/admin/rechnungen"]'));
    }

    private function dealWithInvoiceTask(AdminUser $assignee, TaskKind $kind = TaskKind::Invoice): Deal
    {
        $deal = DealFactory::createOne(['package' => Package::Premium, 'amountRappen' => 120_000]);
        TaskFactory::createOne(['title' => self::TITLE, 'assignee' => $assignee, 'deal' => $deal, 'kind' => $kind]);

        return $deal;
    }

    private function open(string $page, Deal $deal): Crawler
    {
        $crawler = $this->client->request('GET', strtr($page, ['{deal}' => $deal->id(), '{company}' => $deal->company()->id()]));
        self::assertResponseIsSuccessful();

        return $crawler;
    }
}
