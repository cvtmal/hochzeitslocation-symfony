<?php

declare(strict_types=1);

namespace App\Crm\ValueObject;

/**
 * The templates a flow of the back office uses by name (`crm_email_templates.code`, S38, S41). A migration seeds each row.
 */
enum EmailTemplateCode: string
{
    case Offer = 'offer';
    case RenewalNotice = 'renewal_notice';

    /**
     * @return list<string> the placeholders this flow fills
     */
    public function tokens(): array
    {
        return match ($this) {
            self::Offer => [...MergeFields::TOKENS, ...MergeFields::OFFER_TOKENS],
            self::RenewalNotice => [...MergeFields::TOKENS, ...MergeFields::RENEWAL_TOKENS],
        };
    }
}
