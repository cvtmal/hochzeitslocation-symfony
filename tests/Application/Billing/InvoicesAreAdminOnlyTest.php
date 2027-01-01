<?php

declare(strict_types=1);

namespace App\Tests\Application\Billing;

use App\Admin\ValueObject\AdminRole;
use App\Tests\Support\Billing\ShowsInvoiceScreens;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Routing\RouterInterface;
use Zenstruck\Foundry\Test\Factories;

/**
 * A Mitarbeiter has nothing to do with invoices (S33). What the deal and the Location hide: {@see DealInvoicesPanelTest}.
 */
final class InvoicesAreAdminOnlyTest extends WebTestCase
{
    use Factories;
    use ShowsInvoiceScreens;

    private const string PREFIX = 'admin_billing_invoices';

    /** Methods by route name. */
    private const array ROUTES = [
        self::PREFIX => ['GET'],
        self::PREFIX.'_cancel' => ['POST'],
        self::PREFIX.'_delete' => ['POST'],
        self::PREFIX.'_edit' => ['GET', 'POST'],
        self::PREFIX.'_new' => ['GET', 'POST'],
        self::PREFIX.'_pdf' => ['GET'],
        self::PREFIX.'_refresh' => ['POST'],
        self::PREFIX.'_refresh_all' => ['POST'],
        self::PREFIX.'_send' => ['GET', 'POST'],
        self::PREFIX.'_show' => ['GET'],
        self::PREFIX.'_transfer' => ['GET', 'POST'],
    ];

    public function test_the_list_of_routes_is_complete(): void
    {
        $routes = [];
        foreach ($this->router()->getRouteCollection() as $name => $route) {
            if (str_starts_with($name, self::PREFIX)) {
                $routes[$name] = $route->getMethods();
            }
        }
        ksort($routes);

        self::assertSame(self::ROUTES, $routes);
    }

    public function test_a_mitarbeiter_is_refused_everywhere_and_nothing_happens(): void
    {
        $ids = [$this->draft(), $this->issued()];
        $before = $this->stored();
        $calls = $this->billing->totalCalls();
        $this->logInAs(AdminRole::Editor);

        foreach (self::ROUTES as $name => $methods) {
            $needsId = str_contains((string) $this->router()->getRouteCollection()->get($name)?->getPath(), '{id}');
            foreach ($needsId ? $ids : [null] as $id) {
                $url = $this->router()->generate($name, match (true) {
                    null !== $id => ['id' => $id],
                    self::PREFIX.'_new' === $name => ['company' => self::COMPANY],
                    default => [],
                });
                foreach ($methods as $method) {
                    $this->client->request($method, $url, 'POST' === $method ? self::tokens() : [], server: ['HTTP_SEC_FETCH_SITE' => 'same-origin']);
                    self::assertResponseStatusCodeSame(403, $method.' '.$url);
                }
            }
        }

        self::assertSame($before, $this->stored());
        self::assertSame($calls, $this->billing->totalCalls());
    }

    public function test_the_sidebar_has_no_entry(): void
    {
        self::assertContains('Rechnungen', $this->sidebar());

        $this->logInAs(AdminRole::Editor);
        self::assertNotContains('Rechnungen', $this->sidebar());
    }

    /**
     * A good token for every form, so that without the role check a POST would do something.
     *
     * @return array<string, array<string, string>>
     */
    private static function tokens(): array
    {
        $token = ['_token' => 'csrf-token'];

        return [
            'refresh_invoices' => $token,
            'delete_invoice' => $token,
            'cancel_invoice' => $token,
            'refresh_invoice' => $token,
            'transfer' => $token + ['customer' => 'neu'],
            'send_invoice' => $token + ['to' => 'chef@example.ch', 'subject' => 'Rechnung', 'text' => 'Hallo'],
            'invoice' => $token,
        ];
    }

    /**
     * @return array<string, list<array<string, mixed>>> every row by table
     */
    private function stored(): array
    {
        $rows = [];
        foreach (['billing_invoices', 'billing_invoice_lines', 'billing_customers'] as $table) {
            $rows[$table] = $this->connection->fetchAllAssociative(\sprintf('SELECT * FROM %s ORDER BY 1', $table));
        }
        $rows['audit'] = $this->connection->fetchAllAssociative("SELECT id FROM admin_audit_log WHERE subject_type = 'invoice' ORDER BY id");

        return $rows;
    }

    /**
     * @return list<string>
     */
    private function sidebar(): array
    {
        return $this->open('/admin')->filter('.sidebar__label')->each(static fn (Crawler $label): string => $label->text());
    }

    private function router(): RouterInterface
    {
        $router = self::getContainer()->get(RouterInterface::class);
        self::assertInstanceOf(RouterInterface::class, $router);

        return $router;
    }
}
