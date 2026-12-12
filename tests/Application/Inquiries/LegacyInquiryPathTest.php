<?php

declare(strict_types=1);

namespace App\Tests\Application\Inquiries;

use App\Tests\Support\Venues\DetailVenues;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The inquiry form posted to `/hochzeitslocation/{slug}/anfrage` until #64. The old POST answers
 * 308 to `/location/{slug}/anfrage`, which keeps the method and the body; it looks nothing up, so
 * no venue is needed here. The path never answered a GET.
 */
final class LegacyInquiryPathTest extends WebTestCase
{
    private const string OLD = '/hochzeitslocation/'.DetailVenues::FULL_SLUG.'/anfrage';
    private const string NEW = '/location/'.DetailVenues::FULL_SLUG.'/anfrage';

    public function test_the_old_post_moves_permanently_and_keeps_its_method(): void
    {
        $client = self::createClient();

        $client->request('POST', self::OLD, ['inquiry' => ['first_name' => 'Lea']]);
        $response = $client->getResponse();

        self::assertSame(308, $response->getStatusCode());
        self::assertSame(self::NEW, $response->headers->get('Location'));
        self::assertSame('no-store, private', $response->headers->get('Cache-Control'));
    }

    public function test_the_old_path_refuses_a_get(): void
    {
        $client = self::createClient();

        $client->request('GET', self::OLD);

        self::assertResponseStatusCodeSame(405);
    }
}
