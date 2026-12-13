<?php

declare(strict_types=1);

namespace App\Tests\Application\Portal;

use App\Admin\ValueObject\AdminRole;
use App\Media\MediaPaths;
use App\Media\ValueObject\ImageFormat;
use App\Portal\Command\ApprovePartnerSubmission;
use App\Portal\Command\RejectPartnerSubmission;
use App\Shared\Uid\EntityId;
use App\Tests\Application\Crm\ForgedPosts;
use App\Tests\Support\Admin\AdminSession;
use App\Tests\Support\Media\MediaFiles;
use App\Tests\Support\Media\TestImages;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Zenstruck\Foundry\Test\Factories;

/**
 * The staff queue of partner submissions (#84, R-51) at /admin/partner: the rows per status, approve and reject,
 * the refusals, and the sidebar's count.
 */
final class PartnerReviewTest extends WebTestCase
{
    use AdminSession {
        setUp as private startSession;
        tearDown as private endSession;
    }
    use Factories;
    use ForgedPosts;

    private const string QUEUE = '/admin/partner';
    private const string SAME_SITE_TOKEN = 'csrf-token';
    private const array SAME_ORIGIN = ['HTTP_SEC_FETCH_SITE' => 'same-origin'];

    private ?string $upload = null;

    protected function setUp(): void
    {
        $this->startSession();
        $pool = self::getContainer()->get('cache.portal_partner_submit');
        self::assertInstanceOf(CacheItemPoolInterface::class, $pool);
        $pool->clear();
    }

    protected function tearDown(): void
    {
        if (null !== $this->upload) {
            @unlink($this->upload);
        }
        $paths = self::getContainer()->get(MediaPaths::class);
        self::assertInstanceOf(MediaPaths::class, $paths);
        MediaFiles::removeDirectory($paths->mediaRoot().'/partners');
        MediaFiles::removeDirectory($paths->partnerLogoDirectory());
        $this->endSession();
    }

    public function test_a_partner_sent_on_backlink_appears_in_the_queue(): void
    {
        $this->upload = (string) tempnam(sys_get_temp_dir(), 'partner-upload-');
        file_put_contents($this->upload, TestImages::transparentPng(400, 120));
        $this->client->request('POST', '/backlink/einreichen', ['partner_submission' => [
            'name' => 'Studio Licht',
            'site' => 'studio-licht.ch',
            'email' => 'info@studio-licht.ch',
            'category' => 'service:fotograf',
            'region' => 'zuerich',
            'website' => '',
            '_token' => self::SAME_SITE_TOKEN,
        ]], ['partner_submission' => ['logo' => new UploadedFile($this->upload, 'logo.png', 'image/png', null, true)]], self::SAME_ORIGIN);
        self::assertResponseStatusCodeSame(303);
        $id = $this->connection->fetchOne('SELECT id FROM partner_submissions');
        self::assertIsString($id);

        $this->logInAs(AdminRole::Editor);
        $crawler = $this->client->request('GET', self::QUEUE);

        self::assertResponseIsSuccessful();
        $row = $crawler->filter('#partner-submissions tbody tr');
        self::assertCount(1, $row);
        self::assertSame(MediaPaths::partnerLogoUrl($id, 360, ImageFormat::Jpeg), $row->filter('img')->attr('src'));
        self::assertSame('https://studio-licht.ch', $row->filter('a[href="https://studio-licht.ch"]')->text());
        self::assertSame('info@studio-licht.ch', $row->filter('a[href="mailto:info@studio-licht.ch"]')->text());
        self::assertStringContainsString('Studio Licht', $row->text());
        self::assertStringContainsString('Fotografie', $row->text());
        self::assertStringContainsString('Zürich', $row->text());
        self::assertSame('Noch nicht geprüft', $row->filter('.pill')->text());
        self::assertCount(1, $row->filter('button[formaction$="/ablehnen"]'));
        self::assertSame('Freigeben', $row->filter('button[type="submit"]')->first()->text());
    }

    public function test_the_tabs_list_each_status_with_its_count_and_the_link_check(): void
    {
        $this->logInAs(AdminRole::Editor);
        $this->insert('submitted', 'Blumen Muster');
        $this->insert('approved', 'Foto Gut', 'found', '2026-12-12 03:00:00+00', '2026-12-11 09:00:00+00');
        $this->insert('approved', 'Musik Laut', 'not_found', '2026-12-12 03:00:00+00', '2026-12-10 09:00:00+00');
        $this->insert('rejected', 'Spam AG');

        $crawler = $this->client->request('GET', self::QUEUE.'?status=approved');

        self::assertSame(['Eingereicht1', 'Freigegeben2', 'Abgelehnt1'], $crawler->filter('.tabs .tab')->each(static fn (Crawler $tab): string => str_replace(' ', '', $tab->text())));
        self::assertSame('page', $crawler->filter('.tabs .tab')->eq(1)->attr('aria-current'));
        $rows = $crawler->filter('#partner-submissions tbody tr');
        self::assertCount(2, $rows);
        self::assertStringContainsString('Foto Gut', $rows->eq(0)->text(), 'Newest first.');
        self::assertSame(['Link gefunden', 'Link nicht gefunden'], $rows->filter('.pill')->each(static fn (Crawler $pill): string => $pill->text()));
        self::assertStringContainsString('geprüft am 12.12.2026', $rows->eq(0)->text());
        self::assertCount(0, $rows->filter('button[formaction$="/freigeben"], form > button:not([formaction])'));
        self::assertCount(2, $rows->filter('button[formaction$="/ablehnen"]'));
    }

    public function test_an_unknown_status_shows_the_submitted_tab_and_an_empty_one_says_so(): void
    {
        $this->logInAs(AdminRole::Editor);

        $crawler = $this->client->request('GET', self::QUEUE.'?status[]=x');

        self::assertResponseIsSuccessful();
        self::assertSame('page', $crawler->filter('.tabs .tab')->eq(0)->attr('aria-current'));
        self::assertSame('Keine Partner in diesem Status', $crawler->filter('#partner-submissions .empty__title')->text());
    }

    public function test_approve_answers_303_with_a_flash_and_audits(): void
    {
        $staff = $this->logInAs(AdminRole::Editor);
        $id = $this->insert('submitted', 'Blumen Muster');

        $crawler = $this->client->request('GET', self::QUEUE);
        $this->client->submit($crawler->filter('#partner-submissions form')->form());

        self::assertResponseRedirects(self::QUEUE, 303);
        self::assertSame('approved', $this->partnerStatus($id));
        $audit = $this->connection->fetchAllAssociative('SELECT actor_id, subject_type, subject_id FROM admin_audit_log WHERE command = ?', [ApprovePartnerSubmission::class]);
        self::assertSame([['actor_id' => $staff['user']->id(), 'subject_type' => 'partner_submission', 'subject_id' => $id]], $audit);
        self::assertStringContainsString('Partner freigegeben.', $this->client->followRedirect()->filter('.toast--success')->text());
    }

    public function test_reject_answers_303_with_a_flash_back_to_the_tab_it_came_from(): void
    {
        $this->logInAs(AdminRole::Editor);
        $id = $this->insert('approved', 'Foto Gut');

        $crawler = $this->client->request('GET', self::QUEUE.'?status=approved');
        $this->client->submit($crawler->filter('button[formaction$="/ablehnen"]')->form());

        self::assertResponseRedirects(self::QUEUE.'?status=approved', 303);
        self::assertSame('rejected', $this->partnerStatus($id));
        self::assertSame(1, $this->auditCount(RejectPartnerSubmission::class));
        self::assertStringContainsString('Partner abgelehnt.', $this->client->followRedirect()->filter('.toast--success')->text());
    }

    /**
     * @param array<string, string> $token
     * @param array<string, string> $server
     */
    #[DataProvider('forgedPosts')]
    public function test_a_bad_token_changes_nothing(array $token, array $server): void
    {
        $this->logInAs(AdminRole::Editor);
        $id = $this->insert('submitted', 'Blumen Muster');

        foreach (['freigeben', 'ablehnen'] as $decision) {
            $this->client->request('POST', self::QUEUE.'/'.$id.'/'.$decision, $token, server: $server);

            self::assertResponseRedirects(self::QUEUE, 303);
            self::assertStringContainsString('Das hat nicht geklappt.', $this->client->followRedirect()->filter('.toast--error')->text());
        }
        self::assertSame('submitted', $this->partnerStatus($id));
        self::assertSame(0, $this->auditCount(ApprovePartnerSubmission::class) + $this->auditCount(RejectPartnerSubmission::class));
    }

    public function test_a_decision_that_changes_nothing_or_an_unknown_id_sends_no_command(): void
    {
        $this->logInAs(AdminRole::Editor);
        $id = $this->insert('approved', 'Foto Gut');

        foreach ([$id.'/freigeben', EntityId::generate().'/ablehnen'] as $path) {
            $this->client->request('POST', self::QUEUE.'/'.$path, ['_token' => self::SAME_SITE_TOKEN], server: self::SAME_ORIGIN);

            self::assertResponseStatusCodeSame(303);
            self::assertStringContainsString('schon so entschieden', $this->client->followRedirect()->filter('.toast--error')->text());
        }
        self::assertSame(0, $this->auditCount(ApprovePartnerSubmission::class) + $this->auditCount(RejectPartnerSubmission::class));
    }

    public function test_a_visitor_without_a_staff_login_is_sent_to_the_login(): void
    {
        $id = $this->insert('submitted', 'Blumen Muster');

        $this->client->request('GET', self::QUEUE);
        self::assertResponseRedirects('/admin/login');

        $this->client->request('POST', self::QUEUE.'/'.$id.'/freigeben', ['_token' => self::SAME_SITE_TOKEN], server: self::SAME_ORIGIN);
        self::assertResponseRedirects('/admin/login');
        self::assertSame('submitted', $this->partnerStatus($id));
    }

    public function test_the_sidebar_counts_the_submitted_partners(): void
    {
        $this->logInAs(AdminRole::Editor);

        $crawler = $this->client->request('GET', '/admin');
        self::assertCount(1, $crawler->filter('.sidebar a[href="'.self::QUEUE.'"]'));
        self::assertCount(0, $crawler->filter('.sidebar a[href="'.self::QUEUE.'"] .sidebar__badge'));

        $this->insert('submitted', 'Blumen Muster');
        $this->insert('submitted', 'Torten Süss');
        $this->insert('approved', 'Foto Gut');

        $crawler = $this->client->request('GET', '/admin');
        self::assertSame('2', $crawler->filter('.sidebar a[href="'.self::QUEUE.'"] .sidebar__badge')->text());
    }

    private function insert(string $status, string $name, ?string $linkState = null, ?string $checkedAt = null, string $submittedAt = '2026-12-13 10:00:00+00'): string
    {
        $id = EntityId::generate();
        $this->connection->insert('partner_submissions', [
            'id' => $id,
            'name' => $name,
            'website' => 'https://example.ch',
            'email' => 'hallo@example.ch',
            'category' => 'floristik',
            'logo' => '{"width":400,"height":200,"dominantColor":"#aabbcc","variants":{"widths":[360],"formats":["jpg"]}}',
            'logo_extension' => 'png',
            'status' => $status,
            'link_state' => $linkState,
            'link_checked_at' => $checkedAt,
            'submitted_at' => $submittedAt,
            'decided_at' => 'submitted' === $status ? null : '2026-12-13 11:00:00+00',
        ]);

        return $id;
    }

    private function partnerStatus(string $id): string
    {
        return (string) $this->connection->fetchOne('SELECT status FROM partner_submissions WHERE id = ?', [$id]);
    }

    private function auditCount(string $command): int
    {
        return (int) $this->connection->fetchOne('SELECT count(*) FROM admin_audit_log WHERE command = ?', [$command]);
    }
}
