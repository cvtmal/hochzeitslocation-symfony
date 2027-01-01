<?php

declare(strict_types=1);

namespace App\Crm;

use App\Crm\Entity\Deal;

/**
 * Whether the Eintrag still carries what the deal sold (S41): it is the one the deal and its Location share, and its
 * package is the deal's, bought or granted. A downgraded Eintrag has left the contract, which then ends by itself.
 *
 * The rule stands here twice, for a read model and for a handler on its locked rows; change both together.
 */
final class CarriedPackage
{
    /** A condition on `crm_deals d`. */
    public const string SQL = <<<'SQL'
        EXISTS (
            SELECT 1 FROM crm_companies carrier JOIN venues entry ON entry.id = carrier.venue_id
            WHERE carrier.id = d.company_id AND entry.id = d.venue_id AND entry.package = d.package
        )
        SQL;

    private function __construct()
    {
    }

    public static function of(Deal $deal): bool
    {
        $venue = $deal->venue();

        return null !== $venue
            && $deal->company()->venue()?->id() === $venue->id()
            && $deal->package() === $venue->package();
    }
}
