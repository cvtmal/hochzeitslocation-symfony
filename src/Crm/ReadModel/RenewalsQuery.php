<?php

declare(strict_types=1);

namespace App\Crm\ReadModel;

use App\Crm\CarriedPackage;
use App\Crm\ValueObject\RenewalWindow;
use App\Crm\ValueObject\TaskDueDate;
use App\Venues\ValueObject\Package;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Psr\Clock\ClockInterface;

/**
 * The renewals due (CRM-8, D22): won deals, not renewed yet, whose contract ends inside `RenewalWindow`. An open or lost
 * deal has no running contract, and an ended one leaves the widget and the page «Verlängerungen» until it has rolled
 * (`toRoll()`). One statement each.
 */
final class RenewalsQuery
{
    private const string FROM = ' FROM crm_deals d JOIN crm_deal_stages s ON s.code = d.stage_code ';

    private const string WHERE = <<<'SQL'
        WHERE s.is_won
          AND d.contract_end_on BETWEEN :first AND :last
        SQL.self::NOT_RENEWED;

    /**
     * No later deal in its place: none that names it, and no won one on the same Eintrag that ends later and whose package
     * that Eintrag carries (`CarriedPackage`, asked of the other deal). Without the package the other one never rolls, so
     * it replaces nothing, however late it ends (D-090). `DealRepository::isRenewed()` is the same rule for one deal;
     * change both together.
     */
    private const string NOT_RENEWED = <<<'SQL'
         AND NOT EXISTS (SELECT 1 FROM crm_deals n WHERE n.renewed_from_id = d.id)
         AND NOT EXISTS (
            SELECT 1 FROM crm_deals n JOIN crm_deal_stages ns ON ns.code = n.stage_code
            JOIN crm_companies nc ON nc.id = n.company_id AND nc.venue_id = n.venue_id
            JOIN venues nv ON nv.id = n.venue_id AND nv.package = n.package
            WHERE ns.is_won AND n.venue_id = d.venue_id AND (n.contract_end_on, n.id) > (d.contract_end_on, d.id)
         )
        SQL;

    private const string SCOPE = self::FROM.self::WHERE;

    /** The running term only: a cancellation of an earlier end says nothing about this one. */
    private const string NOT_CANCELLED = <<<'SQL'
         AND NOT EXISTS (
            SELECT 1 FROM crm_renewals r
            WHERE r.deal_id = d.id AND r.contract_end_on = d.contract_end_on AND r.cancelled_at IS NOT NULL
         )
        SQL;

    /** The join on the end is why a corrected or rolled term has no notice yet. */
    private const string LIST_COLUMNS = <<<'SQL'
        SELECT d.id, d.name, d.package, d.contract_end_on, c.id AS company_id, c.name AS company_name,
               r.notice_sent_at, r.notice_recipient_name, r.cancelled_at,
               EXISTS (SELECT 1 FROM crm_contacts p WHERE p.company_id = d.company_id AND p.email IS NOT NULL) AS has_recipient,
        SQL.' '.CarriedPackage::SQL.' AS renews ';

    private const string LIST_JOINS = <<<'SQL'
        JOIN crm_companies c ON c.id = d.company_id
        LEFT JOIN crm_renewals r ON r.deal_id = d.id AND r.contract_end_on = d.contract_end_on
        SQL;

    public function __construct(
        private readonly Connection $connection,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * The soonest ends, with the total inside the window.
     */
    public function upcoming(int $limit): RenewalPreview
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT d.id, d.package, d.contract_end_on, d.amount_rappen,'
            .' (SELECT c.name FROM crm_companies c WHERE c.id = d.company_id) AS company_name, COUNT(*) OVER () AS total '
            .self::SCOPE
            .' ORDER BY d.contract_end_on, d.id LIMIT :limit',
            $this->window() + ['limit' => $limit],
            ['limit' => ParameterType::INTEGER],
        );

        return new RenewalPreview(array_map(self::row(...), $rows), (int) ($rows[0]['total'] ?? 0));
    }

    /**
     * Every contract of the window, the soonest end first, each with the notice and the cancellation of its running term.
     *
     * @return list<RenewalListRow>
     */
    public function all(): array
    {
        return array_map(self::listRow(...), $this->connection->fetchAllAssociative(
            self::LIST_COLUMNS.self::FROM.self::LIST_JOINS.' '.self::WHERE.' ORDER BY d.contract_end_on, d.id',
            $this->window(),
        ));
    }

    /**
     * The deals `app:crm:renewal-tasks` still has to write a task for. The done task of a term counts: it is not created
     * again until the contract has rolled. A cancelled term needs no reminder, nor does one that will not renew because
     * the Eintrag does not carry its package. `CreateRenewalTaskHandler` asks the same of the locked row.
     *
     * @return list<string>
     */
    public function withoutTask(): array
    {
        return array_map(strval(...), $this->connection->fetchFirstColumn(
            'SELECT d.id '.self::SCOPE
            .' AND NOT EXISTS (SELECT 1 FROM crm_tasks t WHERE t.deal_id = d.id AND t.is_renewal)'
            .' AND '.CarriedPackage::SQL
            .self::NOT_CANCELLED
            .' ORDER BY d.contract_end_on, d.id',
            $this->window(),
        ));
    }

    /**
     * The contracts `app:crm:roll-contracts` moves on (S41): won, ended today or earlier, not cancelled for that end, not
     * replaced by a later deal, and still carried by their Eintrag. `RollContractHandler::rolls()` is the same rule on the
     * locked rows.
     *
     * @return list<string>
     */
    public function toRoll(): array
    {
        return array_map(strval(...), $this->connection->fetchFirstColumn(
            'SELECT d.id '.self::FROM
            .'WHERE s.is_won AND d.contract_end_on <= :today AND '.CarriedPackage::SQL
            .self::NOT_RENEWED.self::NOT_CANCELLED
            .' ORDER BY d.contract_end_on, d.id',
            ['today' => TaskDueDate::today($this->clock->now())],
        ));
    }

    /**
     * @return array{first: string, last: string}
     */
    private function window(): array
    {
        $window = RenewalWindow::at($this->clock->now());

        return ['first' => $window->first, 'last' => $window->last];
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function listRow(array $row): RenewalListRow
    {
        $end = new \DateTimeImmutable((string) $row['contract_end_on']);

        return new RenewalListRow(
            (string) $row['id'],
            (string) $row['name'],
            (string) $row['company_id'],
            (string) $row['company_name'],
            null === $row['package'] ? null : Package::from((string) $row['package']),
            $end,
            RenewalWindow::cancelUntil($end),
            null === $row['notice_sent_at'] ? null : new \DateTimeImmutable((string) $row['notice_sent_at']),
            null === $row['notice_recipient_name'] ? null : (string) $row['notice_recipient_name'],
            (bool) $row['has_recipient'],
            null === $row['cancelled_at'] ? null : new \DateTimeImmutable((string) $row['cancelled_at']),
            (bool) $row['renews'],
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function row(array $row): RenewalRow
    {
        return new RenewalRow(
            (string) $row['id'],
            (string) $row['company_name'],
            null === $row['package'] ? null : Package::from((string) $row['package']),
            new \DateTimeImmutable((string) $row['contract_end_on']),
            null === $row['amount_rappen'] ? null : (int) $row['amount_rappen'],
        );
    }
}
