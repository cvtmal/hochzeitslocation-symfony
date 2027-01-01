<?php

declare(strict_types=1);

namespace App\Crm\ValueObject;

/**
 * The templates a flow of the back office uses by name (`crm_email_templates.code`, S38). A migration seeds each row.
 */
enum EmailTemplateCode: string
{
    case Offer = 'offer';

    /**
     * @return list<string> the placeholders this flow fills
     */
    public function tokens(): array
    {
        return match ($this) {
            self::Offer => [...MergeFields::TOKENS, ...MergeFields::OFFER_TOKENS],
        };
    }
}
