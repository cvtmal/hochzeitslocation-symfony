<?php

declare(strict_types=1);

namespace App\Tests\Integration\Venues;

use App\Factory\VenueFactory;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Venues\Command\ChangeVenueBilling;
use App\Venues\Exception\StaleEdit;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Zenstruck\Foundry\Test\Factories;

/**
 * ChangeVenueBilling of #79 through command.bus against app_test in a rolled-back transaction: the
 * company name and the billing address stored and cleared, the audit row naming fields only, no
 * listings purge, and the stale token.
 */
final class VenueBillingCommandTest extends KernelTestCase
{
    use DispatchesVenueCommands;
    use Factories;
    use ImportsTownDataset;
    use RollsBackDatabase;

    public function test_the_company_name_and_address_are_stored_and_cleared(): void
    {
        $venue = VenueFactory::createOne();
        $this->ageVenue($venue);
        $token = $this->token($venue);

        $this->dispatch(new ChangeVenueBilling($venue->number(), $token, ['legalName', 'billingAddress'], 'Muster Events GmbH', "Seestrasse 1\n8706 Meilen"));

        $saved = $this->reload($venue);
        self::assertSame('Muster Events GmbH', $saved->legalName());
        self::assertSame("Seestrasse 1\n8706 Meilen", $saved->billingAddress());
        self::assertNotNull($saved->cmsEditedAt());
        self::assertNotSame($token, $this->token($venue));
        self::assertSame([$venue->number()], $this->purger()->venues);
        self::assertSame(0, $this->purger()->listings);
        self::assertEquals(
            [['command' => ChangeVenueBilling::class, 'changes' => ['changed' => ['legalName', 'billingAddress']]]],
            $this->auditRows($venue->number()),
        );

        $this->dispatch(new ChangeVenueBilling($venue->number(), $this->token($venue), ['legalName', 'billingAddress'], null, null));

        $cleared = $this->reload($venue);
        self::assertNull($cleared->legalName());
        self::assertNull($cleared->billingAddress());
    }

    public function test_a_stale_token_is_refused(): void
    {
        $venue = VenueFactory::createOne();
        $stale = (string) ((int) $this->token($venue) - 60);

        try {
            $this->dispatch(new ChangeVenueBilling($venue->number(), $stale, ['legalName'], 'Muster Events GmbH', null));
            self::fail('The save should be refused as stale.');
        } catch (HandlerFailedException $failure) {
            self::assertCount(1, $failure->getWrappedExceptions(StaleEdit::class));
        }

        self::assertNull($this->reload($venue)->legalName());
        self::assertSame([], $this->auditRows($venue->number()));
    }
}
