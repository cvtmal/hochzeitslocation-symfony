<?php

declare(strict_types=1);

namespace App\Tests\Application\Inquiries;

use App\Admin\ValueObject\AdminRole;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Admin\AdminSession;
use App\Tests\Support\Inquiries\InquiryFormFields;
use App\Tests\Support\Venues\DetailVenues;
use App\Venues\ValueObject\Package;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Mime\Email;
use Zenstruck\Foundry\Test\Factories;

/**
 * No package hides the Wunschtermin, the phone or the budget of an inquiry (S19, carried forward from #62): the
 * form asks for them, both mails print them and the CRM pane lists them, whatever the venue bought. A package
 * decides what the profile shows, never what a couple can tell the venue.
 */
final class InquiryFieldsByPackageTest extends WebTestCase
{
    use AdminSession {
        setUp as private startAdminSession;
    }
    use Factories;
    use ImportsTownDataset;

    private const string PAGE = '/location/'.DetailVenues::FULL_SLUG;
    private const string OVERRIDE = 'override@hochzeitslocation.test';
    private const string GUEST = 'anna@example.ch';
    private const array FACTS = ['Wunschtermin' => '15.06.2030', 'Budget pro Gast' => 'CHF 120–200', 'Telefon' => '044 123 45 67'];

    protected function setUp(): void
    {
        $this->startAdminSession();

        // The submit limiter's pool outlives a test, and every case here posts once.
        $pool = self::getContainer()->get('cache.inquiry_submit');
        self::assertInstanceOf(CacheItemPoolInterface::class, $pool);
        $pool->clear();
    }

    #[DataProvider('packages')]
    public function test_date_phone_and_budget_reach_the_form_both_mails_and_the_crm_pane(Package $package): void
    {
        $venue = DetailVenues::full($this->entityManager());
        $venue->changePackage($package, null);
        $this->entityManager()->flush();

        $crawler = $this->client->request('GET', self::PAGE);

        self::assertResponseIsSuccessful();
        foreach (['eventDate', 'phone', 'budget'] as $field) {
            self::assertCount(1, $crawler->filter(\sprintf('#anfrage label[for="inquiry_%s"]', $field)), $field);
            self::assertCount(1, $crawler->filter('#anfrage #inquiry_'.$field), $field);
        }

        $this->client->request(
            'POST',
            self::PAGE.'/anfrage',
            InquiryFormFields::valid(['eventDate' => '2030-06-15', 'budget' => '120_200', 'email' => self::GUEST]),
            [],
            ['HTTP_SEC_FETCH_SITE' => 'same-origin'],
        );

        self::assertResponseStatusCodeSame(303);
        self::assertEmailCount(2);
        $recipients = [];
        foreach (self::getMailerMessages() as $mail) {
            self::assertInstanceOf(Email::class, $mail);
            $recipient = $mail->getTo()[0]->getAddress();
            $recipients[] = $recipient;
            foreach (self::FACTS as $label => $value) {
                self::assertStringContainsString($label.': '.$value, (string) $mail->getTextBody(), $recipient);
                self::assertStringContainsString($label, (string) $mail->getHtmlBody(), $recipient);
                self::assertStringContainsString($value, (string) $mail->getHtmlBody(), $recipient);
            }
        }
        // The venue mail goes to the test override, the guest copy to the couple.
        self::assertSame([self::OVERRIDE, self::GUEST], $recipients);

        $this->logInAs(AdminRole::Editor);
        $detail = $this->client->request('GET', '/admin/crm/anfragen')->filter('#anfrage-detail');

        self::assertResponseIsSuccessful();
        self::assertSame('Anna Muster', $detail->filter('h2')->text());
        $labels = $detail->filter('.crm-inbox__facts dt')->each(static fn (Crawler $label): string => $label->text());
        $values = $detail->filter('.crm-inbox__facts dd')->each(static fn (Crawler $value): string => $value->text());
        self::assertSame(self::FACTS, array_intersect_key(array_combine($labels, $values), self::FACTS));
    }

    /**
     * @return iterable<string, array{Package}>
     */
    public static function packages(): iterable
    {
        foreach (Package::cases() as $package) {
            yield $package->value => [$package];
        }
    }
}
