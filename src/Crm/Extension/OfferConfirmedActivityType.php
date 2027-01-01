<?php

declare(strict_types=1);

namespace App\Crm\Extension;

use App\Admin\Extension\TimelineActivityType;
use App\Crm\Entity\ActivityType;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * A venue confirmed its offer on the public page (#124). Only the system writes it, so nobody composes one.
 */
final class OfferConfirmedActivityType implements TimelineActivityType
{
    public function code(): string
    {
        return ActivityType::OFFER_CONFIRMED;
    }

    public function label(): TranslatableInterface
    {
        return new TranslatableMessage('activity.type.offer_confirmed', [], 'crm');
    }

    public function priority(): int
    {
        return 55;
    }

    public function requiredRole(): string
    {
        return 'ROLE_EDITOR';
    }

    public function composable(): bool
    {
        return false;
    }
}
