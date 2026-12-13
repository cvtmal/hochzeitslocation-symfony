<?php

declare(strict_types=1);

namespace App\Tests\Integration\Portal;

use App\Portal\Console\CheckPartnerLinksCommand;
use App\Portal\PartnerLinkChecker;
use App\Portal\ReadModel\PartnerSubmissionQueue;
use App\Portal\ReadModel\PartnerSubmissionRow;
use App\Portal\ValueObject\PartnerLinkState;
use App\Portal\ValueObject\PartnerStatus;
use App\Shared\Uid\EntityId;
use App\Tests\Support\Admin\RollsBackDatabase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\NoPrivateNetworkHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * `app:portal:check-partner-links` (#84, R-51) against app_test and a mocked web: one partner links here, one does not,
 * a rejected one is skipped, a dry run writes nothing, and the queue then shows the finding and its time.
 */
final class CheckPartnerLinksCommandTest extends KernelTestCase
{
    use RollsBackDatabase {
        setUp as private openTransaction;
    }

    private const string NOW = '2026-12-14 03:30:00+00';

    /** @var list<string> */
    private array $requested = [];

    protected function setUp(): void
    {
        $this->openTransaction();
        $this->requested = [];
    }

    public function test_the_wired_client_refuses_private_networks(): void
    {
        $client = (new \ReflectionProperty(PartnerLinkChecker::class, 'client'))->getValue($this->service(PartnerLinkChecker::class));
        self::assertInstanceOf(NoPrivateNetworkHttpClient::class, $client);
    }

    public function test_it_records_found_and_not_found_and_skips_rejected_rows(): void
    {
        $linking = $this->insert('https://linking.example/');
        $silent = $this->insert('https://silent.example/');
        $rejected = $this->insert('https://rejected.example/', ['status' => 'rejected', 'decided_at' => '2026-12-13 12:00:00+00']);

        [$status, $output] = $this->checkLinks();

        self::assertSame(Command::SUCCESS, $status);
        self::assertSame('2 geprüft, 1 gefunden, 1 nicht gefunden.', trim($output));
        self::assertSame(['https://linking.example/', 'https://silent.example/'], $this->requested);
        self::assertSame(['found', self::NOW], $this->linkCheck($linking));
        self::assertSame(['not_found', self::NOW], $this->linkCheck($silent));
        self::assertSame([null, null], $this->linkCheck($rejected));

        $rows = $this->service(PartnerSubmissionQueue::class)->byStatus(PartnerStatus::Submitted, 1);
        $byId = array_combine(array_map(static fn (PartnerSubmissionRow $row): string => $row->id, $rows), $rows);
        self::assertSame(PartnerLinkState::Found, $byId[$linking]->linkState);
        self::assertEquals(new \DateTimeImmutable(self::NOW), $byId[$linking]->linkCheckedAt);
    }

    public function test_a_good_night_under_quiet_prints_nothing(): void
    {
        $this->insert('https://linking.example/');

        [$status, $output] = $this->checkLinks(quiet: true);

        self::assertSame(Command::SUCCESS, $status);
        self::assertSame('', trim($output));
    }

    public function test_a_dry_run_prints_each_finding_and_records_nothing(): void
    {
        $linking = $this->insert('https://linking.example/');
        $this->insert('https://silent.example/');

        [$status, $output] = $this->checkLinks(dryRun: true);

        self::assertSame(Command::SUCCESS, $status);
        self::assertStringContainsString('https://linking.example/: gefunden', $output);
        self::assertStringContainsString('https://silent.example/: nicht gefunden', $output);
        self::assertStringContainsString('2 geprüft, 1 gefunden, 1 nicht gefunden.', $output);
        self::assertSame([null, null], $this->linkCheck($linking));
    }

    public function test_the_least_recently_checked_come_first(): void
    {
        $queue = $this->service(PartnerSubmissionQueue::class);
        $old = $this->insert('https://old.example/', ['link_state' => 'found', 'link_checked_at' => '2026-12-01 03:00:00+00']);
        $recent = $this->insert('https://recent.example/', ['link_state' => 'found', 'link_checked_at' => '2026-12-13 03:00:00+00']);
        $never = $this->insert('https://never.example/');

        self::assertSame([$never, $old, $recent], array_column($queue->dueForLinkCheck(), 'id'));
        self::assertSame([$never], array_column($queue->dueForLinkCheck(1), 'id'));
    }

    /**
     * @return array{int, string}
     */
    private function checkLinks(bool $dryRun = false, bool $quiet = false): array
    {
        $web = new MockHttpClient(function (string $method, string $url): ResponseInterface {
            $this->requested[] = $url;

            return new MockResponse(str_contains($url, 'linking')
                ? '<footer><a href="https://www.hochzeitslocation.ch/"><img alt="x"></a></footer>'
                : '<footer>Wir heiraten auf hochzeitslocation.ch</footer>');
        });
        $command = new CheckPartnerLinksCommand(
            $this->service(PartnerSubmissionQueue::class),
            new PartnerLinkChecker($web, 'https://www.hochzeitslocation.ch'),
            $this->service(MessageBusInterface::class, 'command.bus'),
            new MockClock(new \DateTimeImmutable(self::NOW)),
        );
        $application = new Application(self::$kernel ?? self::bootKernel());
        $application->addCommand($command);
        $tester = new CommandTester($application->find('app:portal:check-partner-links'));
        $tester->execute($dryRun ? ['--dry-run' => true] : [], ['verbosity' => $quiet ? OutputInterface::VERBOSITY_QUIET : OutputInterface::VERBOSITY_NORMAL]);

        return [$tester->getStatusCode(), $tester->getDisplay()];
    }

    /**
     * @return array{?string, ?string}
     */
    private function linkCheck(string $id): array
    {
        $row = $this->connection->fetchAssociative(
            "SELECT link_state, to_char(link_checked_at AT TIME ZONE 'UTC', 'YYYY-MM-DD HH24:MI:SS') || '+00' AS checked FROM partner_submissions WHERE id = ?",
            [$id],
        );
        self::assertIsArray($row);

        return [null === $row['link_state'] ? null : (string) $row['link_state'], null === $row['link_state'] ? null : (string) $row['checked']];
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function service(string $class, ?string $id = null): object
    {
        $service = self::getContainer()->get($id ?? $class);
        self::assertInstanceOf($class, $service);

        return $service;
    }

    /**
     * @param array<string, string> $values
     */
    private function insert(string $website, array $values = []): string
    {
        $id = EntityId::generate();
        $this->connection->insert('partner_submissions', $values + [
            'id' => $id,
            'name' => 'Blumen Muster',
            'website' => $website,
            'email' => 'hallo@blumen-muster.ch',
            'category' => 'floristik',
            'logo' => '{"width":400,"height":200,"dominantColor":"#aabbcc","variants":{"widths":[360],"formats":["jpg"]}}',
            'logo_extension' => 'png',
            'submitted_at' => '2026-12-13 10:00:00+00',
        ]);

        return $id;
    }
}
