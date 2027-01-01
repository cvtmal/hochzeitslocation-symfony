<?php

declare(strict_types=1);

namespace App\Tests\Application\Portal;

use App\Factory\PortalVenueAccessFactory;
use App\Tests\Support\Portal\PortalSession;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;

/**
 * `/konto` shares the back office's top bar and scripts, but the bell (#118) is for staff.
 */
final class AdminNotificationBellTest extends WebTestCase
{
    use Factories;
    use PortalSession;

    public function test_the_manager_area_has_no_bell(): void
    {
        PortalVenueAccessFactory::new()->active()->create(['user' => $this->logInAsManager()]);

        $crawler = $this->client->request('GET', '/konto');

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('.topbar'));
        self::assertCount(0, $crawler->filter('[data-notifications]'));
    }
}
