<?php

declare(strict_types=1);

namespace App\Crm\CommandHandler;

use App\Crm\Command\ChangeContractTerm;
use App\Crm\ContractTermWriter;
use App\Crm\Exception\ContractEndsBeforeStart;
use App\Crm\Exception\StaleProperty;
use App\Crm\Repository\CompanyRepository;
use App\Crm\Repository\DealRepository;
use App\Shared\Messenger\CommandHandlerInterface;

/**
 * Under the row locks, company then deal (D11): the stored pair again is a no-op, an expected pair that differs from it
 * is StaleProperty. Any deal, won or not, because one that left «Gewonnen» keeps its dates and somebody has to be able
 * to correct them.
 */
final class ChangeContractTermHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly CompanyRepository $companies,
        private readonly DealRepository $deals,
        private readonly ContractTermWriter $term,
    ) {
    }

    public function __invoke(ChangeContractTerm $command): void
    {
        $this->companies->lock($this->deals->companyIdOf($command->dealId));
        $deal = $this->deals->lock($command->dealId);

        $stored = self::days($deal->contractStartOn(), $deal->contractEndOn());
        [$start, $end] = self::days($command->startOn, $command->endOn);
        if ([$start, $end] === $stored) {
            return;
        }
        if (self::days($command->expectedStartOn, $command->expectedEndOn) !== $stored) {
            throw StaleProperty::forField('contract_term');
        }
        if (null !== $start && null !== $end && $end < $start) {
            throw ContractEndsBeforeStart::forDeal($deal->id());
        }

        $this->term->write($deal, $command->startOn, $command->endOn);
    }

    /**
     * @return array{?string, ?string}
     */
    private static function days(?\DateTimeImmutable $start, ?\DateTimeImmutable $end): array
    {
        return [$start?->format('Y-m-d'), $end?->format('Y-m-d')];
    }
}
