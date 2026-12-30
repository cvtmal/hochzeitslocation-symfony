<?php

declare(strict_types=1);

namespace App\Admin\Security;

use Scheb\TwoFactorBundle\Security\TwoFactor\AuthenticationContextInterface;
use Scheb\TwoFactorBundle\Security\TwoFactor\Condition\TwoFactorConditionInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The owner switched the second factor off on 2026-12-30 and may bring it back, so everything behind it
 * stays in place. This is the one place that reads the switch (`ADMIN_TOTP_REQUIRED`): scheb asks it before
 * the code step (`two_factor_condition`), and the forced enrolment, the enrolment page and the users screen
 * ask it too.
 */
final readonly class TotpRequirement implements TwoFactorConditionInterface
{
    public function __construct(
        #[Autowire(env: 'bool:ADMIN_TOTP_REQUIRED')]
        private bool $required,
    ) {
    }

    public function required(): bool
    {
        return $this->required;
    }

    public function shouldPerformTwoFactorAuthentication(AuthenticationContextInterface $context): bool
    {
        return $this->required;
    }
}
