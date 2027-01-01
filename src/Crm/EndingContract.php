<?php

declare(strict_types=1);

namespace App\Crm;

use App\Crm\Entity\Deal;
use App\Crm\Exception\DealNotRenewable;
use App\Crm\Exception\StaleProperty;
use App\Crm\Repository\DealRepository;
use App\Crm\ValueObject\RenewalWindow;

/**
 * What both actions of the list «Verlängerungen» ask of a deal first (S41): a won contract that ends inside
 * `RenewalWindow`, no later deal in its place (the scope of `RenewalsQuery`, on the locked row), an Eintrag that carries
 * the package, and the end the person saw. Without the package the contract ends by itself, so there is nothing to
 * announce and nothing to cancel. Whether the term is cancelled is the caller's question. The caller holds the deal's lock.
 */
final readonly class EndingContract
{
    public function __construct(private DealRepository $deals)
    {
    }

    /**
     * @param ?\DateTimeImmutable $expected the end the form was filled with; null is an unreadable one and never matches
     *
     * @throws DealNotRenewable
     * @throws StaleProperty
     */
    public function endOf(Deal $deal, ?\DateTimeImmutable $expected, \DateTimeImmutable $now): \DateTimeImmutable
    {
        $end = $deal->contractEndOn();
        if (!$deal->stage()->isWon() || null === $end) {
            throw DealNotRenewable::noRunningContract($deal->id());
        }
        if (!RenewalWindow::at($now)->contains($end)) {
            throw DealNotRenewable::outsideWindow($deal->id());
        }
        if ($this->deals->isRenewed($deal->id())) {
            throw DealNotRenewable::alreadyRenewed($deal->id());
        }
        if (!CarriedPackage::of($deal)) {
            throw DealNotRenewable::notCarried($deal->id());
        }
        if ($expected?->format('Y-m-d') !== $end->format('Y-m-d')) {
            throw StaleProperty::forField('contract_term');
        }

        return $end;
    }
}
