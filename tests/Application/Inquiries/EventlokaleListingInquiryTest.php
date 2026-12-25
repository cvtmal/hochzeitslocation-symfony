<?php

declare(strict_types=1);

namespace App\Tests\Application\Inquiries;

use App\Crm\EventlokaleCache;
use App\Crm\EventlokaleVenueExporter;
use App\Inquiries\Mailer\InquiryMailer;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Crm\CustomerSheetCsv;
use App\Tests\Support\Crm\EventlokalePayloads;
use App\Tests\Support\Inquiries\InquiryFormFields;
use App\Tests\Support\Inquiries\SubmitsInquiries;
use App\Tests\Support\Media\MediaFiles;
use App\Tests\Support\Venues\DetailVenues;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Mime\Email;
use Zenstruck\Foundry\Test\Factories;

/**
 * Owner decision O-3: a couple contacts a listing made from the eventlokale crawl exactly as any other
 * venue. The listing comes in the real way (export, then content import); it then takes a single and a
 * batch inquiry, and its venue mail is the mail of an ordinary venue, word for word.
 */
final class EventlokaleListingInquiryTest extends WebTestCase
{
    use Factories;
    use ImportsTownDataset;
    use SubmitsInquiries;

    private const string LISTING_EMAIL = 'feiern@crawl-listing.example.test';
    private const string ORDINARY_EMAIL = 'info@gewohnt.example.test';

    private string $root;

    protected function setUp(): void
    {
        $this->start();
        $kernel = self::$kernel;
        self::assertNotNull($kernel);
        $this->root = $kernel->getProjectDir().'/var/test-content-listing-'.uniqid();

        $cache = new EventlokaleCache($this->root);
        $cache->writeTaxonomies(['taxonomies' => ['buildings' => [['id' => 1, 'name' => 'Schloss']], 'locations' => []]]);
        $cache->writeIndex([EventlokalePayloads::listItem(501, ['zip' => '8001', 'place' => 'Zürich', 'main_building_type_name' => 'Schloss', 'all_taxonomies_ids' => '1'])], 1, new \DateTimeImmutable());
        $cache->writeDetail(501, EventlokalePayloads::detail(501, ['general_data' => ['full_name' => 'Schloss Crawlberg', 'website' => null], 'owner' => ['email' => self::LISTING_EMAIL, 'website' => null, 'phone' => '044 000 00 00']]));
        CustomerSheetCsv::write($this->root.'/'.EventlokaleVenueExporter::CUSTOMER_SHEET, [CustomerSheetCsv::row()]);

        $application = new Application($kernel);
        $export = new CommandTester($application->find('app:crm:export-eventlokale-venues'));
        self::assertSame(Command::SUCCESS, $export->execute(['path' => $this->root]), $export->getDisplay());
        $import = new CommandTester($application->find('app:venues:import'));
        self::assertSame(Command::SUCCESS, $import->execute(['path' => EventlokaleVenueExporter::listingsRoot($this->root)]), $import->getDisplay());
    }

    protected function tearDown(): void
    {
        $this->finish();
        MediaFiles::removeDirectory($this->root);
        parent::tearDown();
    }

    public function test_a_single_inquiry_reaches_the_listing_with_the_mail_of_any_other_venue(): void
    {
        $listing = $this->listing();
        self::assertSame(['free', 'published', self::LISTING_EMAIL], [$listing['package'], $listing['status'], $listing['inquiry_email']]);
        $ordinary = DetailVenues::minimal('gasthof-gewohnt', 'Gasthof Gewohnt');
        $ordinary->changeContact(null, self::ORDINARY_EMAIL, null, null);
        $this->em->flush();

        $this->post((string) $listing['slug'], InquiryFormFields::valid(['eventDate' => '2030-06-15', 'budget' => '120_200']));
        self::assertResponseStatusCodeSame(303);
        $toListing = $this->venueMail(self::LISTING_EMAIL);

        $this->post('gasthof-gewohnt', InquiryFormFields::valid(['eventDate' => '2030-06-15', 'budget' => '120_200']));
        self::assertResponseStatusCodeSame(303);
        $toOrdinary = $this->venueMail(self::ORDINARY_EMAIL);

        $rows = $this->rows();
        self::assertSame([self::LISTING_EMAIL, self::ORDINARY_EMAIL], array_column($rows, 'recipient_email'));
        self::assertSame(['sent', 'sent'], array_column($rows, 'venue_mail_status'));
        self::assertSame(['sent', 'sent'], array_column($rows, 'guest_mail_status'));

        // Only the venue's name and slug may differ, and the random id of the inline logo part.
        $neutral = static fn (?string $text, string $name, string $slug): string => (string) preg_replace('/cid:[0-9a-f]+@symfony/', 'cid:logo', str_replace([$name, $slug], ['<venue>', '<slug>'], (string) $text));
        self::assertSame(
            $neutral($toOrdinary->getSubject(), 'Gasthof Gewohnt', 'gasthof-gewohnt'),
            $neutral($toListing->getSubject(), 'Schloss Crawlberg', (string) $listing['slug']),
        );
        self::assertSame(
            $neutral((string) $toOrdinary->getTextBody(), 'Gasthof Gewohnt', 'gasthof-gewohnt'),
            $neutral((string) $toListing->getTextBody(), 'Schloss Crawlberg', (string) $listing['slug']),
        );
        self::assertSame(
            $neutral((string) $toOrdinary->getHtmlBody(), 'Gasthof Gewohnt', 'gasthof-gewohnt'),
            $neutral((string) $toListing->getHtmlBody(), 'Schloss Crawlberg', (string) $listing['slug']),
        );
        self::assertSame($toOrdinary->getReplyTo()[0]->getAddress(), $toListing->getReplyTo()[0]->getAddress());
    }

    public function test_a_batch_inquiry_takes_the_listing_next_to_another_venue(): void
    {
        $listing = $this->listing();
        $ordinary = DetailVenues::minimal('gasthof-gewohnt', 'Gasthof Gewohnt');
        $ordinary->changeContact(null, self::ORDINARY_EMAIL, null, null);
        $this->em->flush();

        $crawler = $this->client->request('GET', '/anfrage?'.http_build_query(['nr' => [$listing['number'], $ordinary->number()]]));
        self::assertResponseIsSuccessful();
        self::assertCount(2, $crawler->filter('input[name="nr[]"][checked]'));

        $this->client->request('POST', '/anfrage', InquiryFormFields::valid() + ['nr' => [(string) $listing['number'], (string) $ordinary->number()]], [], ['HTTP_SEC_FETCH_SITE' => 'same-origin']);

        self::assertResponseStatusCodeSame(303);
        $rows = $this->rows();
        self::assertEqualsCanonicalizing([self::LISTING_EMAIL, self::ORDINARY_EMAIL], array_column($rows, 'recipient_email'));
        self::assertSame(['sent', 'sent'], array_column($rows, 'venue_mail_status'));
        self::assertCount(1, array_unique(array_column($rows, 'batch_id')));
        self::assertCount(2, $this->connection->fetchFirstColumn('SELECT inquiry_id FROM crm_inquiry_links'));
    }

    /**
     * @return array<string, mixed>
     */
    private function listing(): array
    {
        $row = $this->connection->fetchAssociative(
            "SELECT v.number, v.package, v.status, v.inquiry_email, t.slug FROM venues v JOIN venue_translations t ON t.venue_id = v.id AND t.locale = 'de' WHERE v.content_key LIKE '%-el501'",
        );
        self::assertIsArray($row);

        return $row;
    }

    /** The venue mail of the last request, found by the address it was meant for (the test env redirects it). */
    private function venueMail(string $recipient): Email
    {
        foreach (self::getMailerEvents() as $event) {
            $message = $event->getMessage();
            if (!$event->isQueued() && $message instanceof Email && $message->getHeaders()->get(InquiryMailer::ORIGINAL_RECIPIENT_HEADER)?->getBodyAsString() === $recipient) {
                return $message;
            }
        }
        self::fail('No venue mail for '.$recipient);
    }
}
