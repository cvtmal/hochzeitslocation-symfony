<?php

declare(strict_types=1);

namespace App\Crm\Command;

/**
 * A venue accepts its offer on the public page (S38). Nobody on staff acts, so it is no `AuditableCommand`: the timeline
 * entry is its record, and the `WinDeal` it dispatches writes an audit row of its own. It carries the offer's id and not
 * the token, so that the token reaches no log.
 */
final readonly class ConfirmDealOffer
{
    /**
     * @param array<string, string> $answers the filled-in ones, by `ConfirmationField::key()`
     */
    public function __construct(
        public string $offerId,
        public array $answers,
    ) {
    }
}
