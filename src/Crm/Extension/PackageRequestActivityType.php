<?php

declare(strict_types=1);

namespace App\Crm\Extension;

use App\Admin\Extension\TimelineActivityType;
use App\Crm\Entity\ActivityType;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * A package request from the price page or the entry flow (#67). Only the system writes it, so nobody composes one.
 */
final class PackageRequestActivityType implements TimelineActivityType
{
    public function code(): string
    {
        return ActivityType::PACKAGE_REQUEST;
    }

    public function label(): TranslatableInterface
    {
        return new TranslatableMessage('activity.type.package_request', [], 'crm');
    }

    public function priority(): int
    {
        return 60;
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
