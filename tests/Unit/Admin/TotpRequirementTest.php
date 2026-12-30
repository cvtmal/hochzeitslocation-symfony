<?php

declare(strict_types=1);

namespace App\Tests\Unit\Admin;

use App\Admin\Security\TotpRequirement;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Scheb\TwoFactorBundle\Security\TwoFactor\AuthenticationContextInterface;

final class TotpRequirementTest extends TestCase
{
    #[TestWith([true])]
    #[TestWith([false])]
    public function test_the_switch_answers_every_caller_alike(bool $required): void
    {
        $requirement = new TotpRequirement($required);

        self::assertSame($required, $requirement->required());
        self::assertSame($required, $requirement->shouldPerformTwoFactorAuthentication(self::createStub(AuthenticationContextInterface::class)));
    }
}
