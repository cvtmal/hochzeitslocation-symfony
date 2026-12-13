<?php

declare(strict_types=1);

namespace App\Inquiries\Command;

/**
 * Sends the couple one confirmation for the rows of one `/anfrage` batch (#74), after each row's
 * `DeliverInquiry`. Safe to dispatch again: a row whose confirmation is recorded is not named
 * twice.
 */
final readonly class ConfirmInquiryBatch
{
    /**
     * @param list<string> $inquiryIds in the order the venues are named in the mail
     */
    public function __construct(
        public array $inquiryIds,
    ) {
    }
}
