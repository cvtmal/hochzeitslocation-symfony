<?php

declare(strict_types=1);

namespace App\Tests\Application\Crm;

use App\Admin\ValueObject\AdminRole;
use App\Factory\DealFactory;
use App\Tests\Support\Admin\AdminSession;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;

final class DealOfferTest extends WebTestCase
{
    use AdminSession;
    use Factories;

    public function test_a_refused_form_comes_back_open_on_the_deal_page(): void
    {
        $this->logInAs(AdminRole::Editor);
        $deal = DealFactory::createOne();
        $crawler = $this->client->request('GET', '/admin/crm/deals/'.$deal->id());

        $crawler = $this->client->submit($crawler->filter('#deal-offer-form')->form(['deal_offer[subject]' => '', 'deal_offer[body]' => 'Mein eigener Text']));

        self::assertResponseStatusCodeSame(422);
        self::assertCount(1, $crawler->filter('dialog#deal-offer[data-dialog-open]'));
        self::assertCount(1, $crawler->filter('#angebot'));
        self::assertStringContainsString('Bitte einen Wert eingeben.', $crawler->filter('#deal-offer-form')->text());
        self::assertSame('Mein eigener Text', $crawler->filter('#deal-offer-form textarea')->text());
        self::assertSame('Deals', $crawler->filter('.sidebar [aria-current]')->text());
    }
}
