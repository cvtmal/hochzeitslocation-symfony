<?php

declare(strict_types=1);

namespace App\Tests\Application\Portal;

use App\Admin\ValueObject\AdminRole;
use App\Factory\AdminUserFactory;
use App\Factory\CompanyFactory;
use App\Factory\PortalUserFactory;
use App\Factory\PortalVenueAccessFactory;
use App\Factory\SubmissionFactory;
use App\Factory\VenueFactory;
use App\Factory\VenuePhotoFactory;
use App\Factory\VenueTranslationFactory;
use App\Portal\Command\AcceptSubmission;
use App\Portal\Command\RejectSubmission;
use App\Portal\Entity\PortalUser;
use App\Portal\Event\LocationAccepted;
use App\Tests\Application\Crm\ForgedPosts;
use App\Tests\Support\Admin\AdminSession;
use App\Tests\Support\Portal\PortalSession;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\Package;
use App\Venues\ValueObject\VenueStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;
use Zenstruck\Foundry\Test\Factories;

/**
 * The tab "Neue Locations" (#45, POR-13): staff accept or send back what a manager submitted.
 */
final class SubmissionReviewTest extends WebTestCase
{
    use AdminSession, PortalSession {
        AdminSession::setUp insteadof PortalSession;
        AdminSession::tearDown insteadof PortalSession;
    }
    use Factories;
    use ForgedPosts;

    private const string QUEUE = '/admin/pruefung?tab=neu';
    private const string BADGE = '.sidebar__item[href="/admin/pruefung"] .sidebar__badge';
    private const string SAME_SITE_TOKEN = 'csrf-token';
    private const array SAME_ORIGIN = ['HTTP_SEC_FETCH_SITE' => 'same-origin'];
    private const string REASON = 'Die Fotos zeigen ein anderes Haus.';

    public function test_the_tab_lists_a_submission_with_its_preview_link(): void
    {
        $this->logInAs();
        $venue = $this->waiting('Seehaus', $this->manager('Petra', 'Keller', 'petra@example.ch'));
        $this->connection->executeStatement('UPDATE venue_translations SET region = ? WHERE venue_id = ?', ['Zürichsee', $venue->id()]);

        $crawler = $this->client->request('GET', self::QUEUE);

        self::assertResponseIsSuccessful();
        $row = $crawler->filter('#review-submissions tbody tr');
        self::assertCount(1, $row);
        self::assertStringContainsString('Seehaus', $row->text());
        self::assertStringContainsString('Zürichsee', $row->text());
        self::assertStringContainsString('Petra Keller', $row->text());
        self::assertSame('Vorschau', $row->filter('a[href="/admin/locations/'.$venue->number().'/vorschau"]')->text());
        $tab = $crawler->filter('.tabs .tab--active');
        self::assertStringContainsString('Neue Einträge', $tab->text());
        self::assertSame('1', trim($tab->filter('.pill')->text()));
    }

    public function test_the_tab_shows_the_note_to_the_team_as_escaped_text(): void
    {
        $this->logInAs();
        $venue = $this->waiting();
        $this->connection->executeStatement('UPDATE venues SET team_note = ? WHERE id = ?', ["Bitte <b>zuerst</b> anrufen.\nDanke & Gruss", $venue->id()]);

        $crawler = $this->client->request('GET', self::QUEUE);

        self::assertResponseIsSuccessful();
        $cell = $crawler->filter('#review-submissions tbody tr td')->first();
        self::assertSame('Seehaus', $cell->filter('a.table__name')->text());
        self::assertSame("Hinweis ans Team:<br>Bitte &lt;b&gt;zuerst&lt;/b&gt; anrufen.<br>\nDanke &amp; Gruss", $cell->filter('div.muted')->html());
    }

    public function test_the_tab_has_no_note_line_without_a_note(): void
    {
        $this->logInAs();
        $this->waiting();

        $crawler = $this->client->request('GET', self::QUEUE);

        self::assertResponseIsSuccessful();
        self::assertSame('Seehaus', $crawler->filter('#review-submissions tbody tr td')->first()->text());
    }

    public function test_the_queue_opens_on_the_only_tab_with_items(): void
    {
        $this->logInAs();
        $this->waiting();

        $crawler = $this->client->request('GET', '/admin/pruefung');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Neue Einträge', $crawler->filter('.tabs .tab--active')->text());
        self::assertCount(1, $crawler->filter('#review-submissions tbody tr'));
    }

    public function test_the_queue_keeps_its_default_tab_when_both_or_neither_have_items(): void
    {
        $this->logInAs();

        $crawler = $this->client->request('GET', '/admin/pruefung');
        self::assertStringContainsString('Zugriffsanfragen', $crawler->filter('.tabs .tab--active')->text());

        $this->waiting();
        PortalVenueAccessFactory::createOne();

        $crawler = $this->client->request('GET', '/admin/pruefung');
        self::assertStringContainsString('Zugriffsanfragen', $crawler->filter('.tabs .tab--active')->text());
        self::assertCount(1, $crawler->filter('#review-requests tbody tr'));
    }

    public function test_an_explicit_tab_wins_over_the_tab_with_items(): void
    {
        $this->logInAs();
        $this->waiting();

        $crawler = $this->client->request('GET', '/admin/pruefung');
        $crawler = $this->client->click($crawler->filter('.tabs a')->first()->link());

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Zugriffsanfragen', $crawler->filter('.tabs .tab--active')->text());
        self::assertCount(0, $crawler->filter('#review-submissions'));

        $this->connection->executeStatement('DELETE FROM portal_submissions');
        PortalVenueAccessFactory::createOne();

        $crawler = $this->client->request('GET', self::QUEUE);

        self::assertStringContainsString('Neue Einträge', $crawler->filter('.tabs .tab--active')->text());
        self::assertSame('Keine neuen Einträge.', $crawler->filter('.empty__title')->text());
    }

    public function test_an_empty_tab_says_so(): void
    {
        $this->logInAs();

        $crawler = $this->client->request('GET', self::QUEUE);

        self::assertSame('Keine neuen Einträge.', $crawler->filter('.empty__title')->text());
    }

    public function test_the_badge_counts_submissions_too(): void
    {
        $this->logInAs();
        PortalVenueAccessFactory::createOne(['venue' => $this->unpublished('Berghof')]);
        $this->waiting();

        $this->client->request('GET', '/admin');

        self::assertSelectorTextSame(self::BADGE, '2');
    }

    public function test_the_widget_total_stays_access_requests_only(): void
    {
        $this->logInAs();
        foreach (range(1, 6) as $request) {
            PortalVenueAccessFactory::createOne(['venue' => $this->unpublished('Berghof '.$request)]);
        }
        $this->waiting();

        $crawler = $this->client->request('GET', '/admin');

        self::assertSelectorTextSame(self::BADGE, '7');
        $widget = $crawler->filter('.widget')->reduce(static fn (Crawler $widget): bool => 'Zugriffsanfragen' === $widget->filter('h2')->text());
        self::assertSame('Alle 6 ansehen', $widget->filter('.widget__head-link a')->text());
    }

    public function test_accept_publishes_mails_and_leaves_the_queue(): void
    {
        $staff = $this->logInAs(AdminRole::Editor);
        $venue = $this->waiting('Seehaus', $this->manager('Petra', 'Keller', 'petra@example.ch'));

        $crawler = $this->client->request('GET', self::QUEUE);
        $this->client->submit($crawler->filter('form[action$="/annehmen"]')->form());

        self::assertResponseRedirects(self::QUEUE, 303);
        self::assertSame('published', $this->venueStatus($venue));
        self::assertSame('accepted', $this->submissionStatus($venue));

        self::assertEmailCount(1);
        $mail = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $mail);
        self::assertEmailAddressContains($mail, 'To', 'petra@example.ch');
        self::assertEmailHeaderSame($mail, 'Subject', 'Seehaus ist online');

        $audit = $this->connection->fetchAllAssociative('SELECT actor_id, subject_type, subject_id FROM admin_audit_log WHERE command = ?', [AcceptSubmission::class]);
        self::assertSame([['actor_id' => $staff['user']->id(), 'subject_type' => 'portal_submission', 'subject_id' => (string) $venue->number()]], $audit);

        $crawler = $this->client->followRedirect();
        self::assertStringContainsString('Eintrag angenommen.', $crawler->filter('.toast--success')->text());
        self::assertCount(0, $crawler->filter('#review-submissions form'));
    }

    public function test_an_accept_publishes_the_order_and_the_mail_announces_the_invoice(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = $this->waiting('Seehaus', $this->manager('Petra', 'Keller', 'petra@example.ch'));
        $this->connection->executeStatement("UPDATE portal_submissions SET requested_package = 'premium', first_submitted_at = '2027-01-15 10:00:00+00' WHERE venue_id = ?", [$venue->id()]);
        $this->portalEntityManager()->clear();
        $accepted = $this->recordAccepts();
        self::assertStringContainsString('Premium', $this->client->request('GET', self::QUEUE)->filter('#review-submissions tbody tr')->text());

        $this->decide($venue);

        self::assertEquals([new LocationAccepted($venue->id(), 'petra@example.ch', Package::Premium, 32500)], $accepted->getArrayCopy());
        $mail = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $mail);
        self::assertEmailHtmlBodyContains($mail, 'Du hast das Paket Premium bestellt.');
    }

    /**
     * A package asked for before the order screen (#131) had no price, so its accept orders nothing.
     */
    public function test_an_accept_of_an_older_wish_is_no_order(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = $this->waiting('Seehaus', $this->manager('Petra', 'Keller', 'petra@example.ch'));
        $this->connection->executeStatement("UPDATE portal_submissions SET requested_package = 'premium', first_submitted_at = NULL WHERE venue_id = ?", [$venue->id()]);
        $this->portalEntityManager()->clear();
        $accepted = $this->recordAccepts();
        self::assertStringContainsString('Premium (nur angefragt)', $this->client->request('GET', self::QUEUE)->filter('#review-submissions tbody tr')->text());

        $this->decide($venue);

        self::assertEquals([new LocationAccepted($venue->id(), 'petra@example.ch', null, null)], $accepted->getArrayCopy());
        $mail = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $mail);
        self::assertEmailHtmlBodyNotContains($mail, 'bestellt');
        self::assertEmailHtmlBodyNotContains($mail, 'CHF');
    }

    public function test_an_accept_of_gratis_names_no_package_and_a_refused_one_publishes_nothing(): void
    {
        $this->logInAs(AdminRole::Editor);
        $accepted = $this->recordAccepts();
        $this->decide($this->waiting('Berghof', photo: false));
        self::assertCount(0, $accepted);

        $venue = $this->waiting('Seehaus', $this->manager('Petra', 'Keller', 'petra@example.ch'));
        $this->decide($venue);

        self::assertEquals([new LocationAccepted($venue->id(), 'petra@example.ch', null, null)], $accepted->getArrayCopy());
    }

    /**
     * G15 (#65): the invoice task follows the change to a paid package, so a first publication writes none, even on a
     * company whose owner could take it.
     */
    public function test_an_accept_publishes_and_writes_no_invoice_task(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = $this->waiting();
        $this->companyOf($venue, ['owner' => AdminUserFactory::createOne()]);

        $this->decide($venue);

        self::assertResponseRedirects(self::QUEUE, 303);
        self::assertSame('published', $this->venueStatus($venue));
        self::assertSame('accepted', $this->submissionStatus($venue));
        self::assertSame(0, $this->connection->fetchOne('SELECT count(*) FROM crm_tasks'));
    }

    /**
     * A mail error PortalMailer does not catch ends the request in a 500. The accept is committed by then and stands.
     */
    public function test_a_throwing_accept_mail_leaves_the_accept_standing(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = $this->waiting('Seehaus', $this->manager('Petra', 'Keller', 'petra@example.ch'));
        self::getContainer()->set('mailer.mailer', new class implements MailerInterface {
            public function send(RawMessage $message, ?Envelope $envelope = null): void
            {
                throw new \LogicException('Not a transport error.');
            }
        });

        $this->decide($venue);

        self::assertResponseStatusCodeSame(500);
        self::assertSame('published', $this->venueStatus($venue));
        self::assertSame('accepted', $this->submissionStatus($venue));
    }

    /**
     * Review m1: a location staff published from the CMS keeps its row `submitted`, so after "offline" it is back in
     * the queue. Neither that first publication nor the later accept writes an invoice task (G15, #65).
     */
    public function test_a_location_published_from_the_cms_and_taken_offline_is_accepted_without_an_invoice_task(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = $this->waiting();
        $this->companyOf($venue, ['owner' => AdminUserFactory::createOne()]);

        $crawler = $this->client->request('GET', '/admin/locations/'.$venue->number());
        $this->client->submit($crawler->filter('form[name="publish"]')->form());
        self::assertSame('published', $this->venueStatus($venue));
        self::assertSame(0, $this->connection->fetchOne('SELECT count(*) FROM crm_tasks'));

        $crawler = $this->client->request('GET', '/admin/locations/'.$venue->number());
        $this->client->submit($crawler->filter('form[name="unpublish"]')->form());
        self::assertSame('submitted', $this->submissionStatus($venue));
        $this->decide($venue);

        self::assertResponseRedirects(self::QUEUE, 303);
        self::assertSame('published', $this->venueStatus($venue));
        self::assertSame('accepted', $this->submissionStatus($venue));
        self::assertSame(0, $this->connection->fetchOne('SELECT count(*) FROM crm_tasks'));
    }

    public function test_accept_with_something_missing_names_it_and_stays_in_the_queue(): void
    {
        $this->logInAs();
        $venue = $this->waiting('Seehaus', photo: false);

        $this->decide($venue);

        self::assertResponseRedirects(self::QUEUE, 303);
        self::assertEmailCount(0);
        self::assertSame('unpublished', $this->venueStatus($venue));
        self::assertSame('submitted', $this->submissionStatus($venue));
        $crawler = $this->client->followRedirect();
        self::assertStringContainsString('noch nicht vollständig. Es fehlt: Mindestens ein Foto', $crawler->filter('.toast--error')->text());
        self::assertCount(1, $crawler->filter('#review-submissions form'));
    }

    public function test_accept_without_a_manager_mails_nobody(): void
    {
        $this->logInAs();
        $venue = $this->waiting();
        $this->connection->executeStatement('UPDATE portal_submissions SET submitted_by = NULL WHERE venue_id = ?', [$venue->id()]);

        $this->decide($venue);

        self::assertResponseRedirects(self::QUEUE, 303);
        self::assertEmailCount(0);
        self::assertSame('published', $this->venueStatus($venue));
    }

    public function test_reject_needs_a_reason(): void
    {
        $this->logInAs();
        $venue = $this->waiting();

        $crawler = $this->client->request('GET', $this->url($venue, 'ablehnen'));
        self::assertResponseIsSuccessful();
        $this->client->submit($crawler->filter('form[name="reject_submission"]')->form(), ['reject_submission[reason]' => '   ']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Bitte gib einen Grund an.');
        self::assertSame('submitted', $this->submissionStatus($venue));
        self::assertEmailCount(0);
    }

    public function test_a_reason_over_the_limit_is_refused(): void
    {
        $this->logInAs();
        $venue = $this->waiting();

        $crawler = $this->client->request('GET', $this->url($venue, 'ablehnen'));
        $this->client->submit($crawler->filter('form[name="reject_submission"]')->form(), ['reject_submission[reason]' => str_repeat('a', 1001)]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'Bitte höchstens 1000 Zeichen eingeben.');
        self::assertSame('submitted', $this->submissionStatus($venue));
    }

    public function test_reject_mails_the_reason_and_the_link_to_the_overview(): void
    {
        $this->logInAs(AdminRole::Editor);
        $manager = $this->createManager(attributes: ['email' => 'petra@example.ch']);
        $venue = $this->waiting('Seehaus', $manager);
        PortalVenueAccessFactory::new()->active()->create(['user' => $manager, 'venue' => $venue]);

        $crawler = $this->client->request('GET', self::QUEUE);
        $this->client->click($crawler->filter('#review-submissions a[href$="/ablehnen"]')->link());
        $this->reject();

        self::assertResponseRedirects(self::QUEUE, 303);
        self::assertSame('rejected', $this->submissionStatus($venue));
        self::assertSame('unpublished', $this->venueStatus($venue));

        self::assertEmailCount(1);
        $mail = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $mail);
        self::assertEmailAddressContains($mail, 'To', 'petra@example.ch');
        self::assertEmailHeaderSame($mail, 'Subject', 'Deine Location Seehaus');
        self::assertEmailHtmlBodyContains($mail, self::REASON);
        self::assertEmailHtmlBodyContains($mail, '/konto/locations/'.$venue->number().'/eintragen/uebersicht');

        self::assertSame(1, (int) $this->connection->fetchOne('SELECT count(*) FROM admin_audit_log WHERE command = ?', [RejectSubmission::class]));
        self::assertStringContainsString('Eintrag abgelehnt.', $this->client->followRedirect()->filter('.toast--success')->text());

        $this->logInAsManager($manager);
        $this->client->request('GET', '/konto/locations/'.$venue->number().'/eintragen/uebersicht');
        self::assertSelectorTextContains('main', self::REASON);
    }

    public function test_reject_and_resubmit_lands_in_the_queue_again(): void
    {
        $manager = $this->createManager();
        $venue = $this->waiting('Seehaus', $manager);
        PortalVenueAccessFactory::new()->active()->create(['user' => $manager, 'venue' => $venue]);
        $this->logInAs();
        $this->client->request('GET', $this->url($venue, 'ablehnen'));
        $this->reject();
        self::assertSame('rejected', $this->submissionStatus($venue));

        $this->logInAsManager($manager);
        $crawler = $this->client->request('GET', '/konto/locations/'.$venue->number().'/eintragen/uebersicht');
        $this->client->submit($crawler->filter('form[name="entry"]')->form(), ['entry[rights]' => '1']);

        self::assertSame('submitted', $this->submissionStatus($venue));
        $crawler = $this->client->request('GET', self::QUEUE);
        self::assertCount(1, $crawler->filter('#review-submissions form'));
    }

    public function test_a_second_accept_says_gone(): void
    {
        $this->logInAs();
        $venue = $this->waiting();

        $this->decide($venue);
        $this->decide($venue);

        self::assertResponseRedirects(self::QUEUE, 303);
        self::assertEmailCount(0);
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT count(*) FROM admin_audit_log WHERE command = ?', [AcceptSubmission::class]));
        self::assertStringContainsString('Diese Anfrage ist nicht mehr offen.', $this->client->followRedirect()->filter('.toast--error')->text());
    }

    public function test_a_row_that_is_gone_redirects_to_the_queue(): void
    {
        $this->logInAs();

        $this->client->request('GET', '/admin/pruefung/neu/999999999/ablehnen');

        self::assertResponseRedirects(self::QUEUE, 303);
        self::assertStringContainsString('Diese Anfrage ist nicht mehr offen.', $this->client->followRedirect()->filter('.toast--error')->text());
    }

    /**
     * @param array<string, string> $token
     * @param array<string, string> $server
     */
    #[DataProvider('forgedPosts')]
    public function test_a_failed_token_changes_nothing(array $token, array $server): void
    {
        $this->logInAs();
        $venue = $this->waiting();

        $this->client->request('POST', $this->url($venue, 'annehmen'), $token, server: $server);

        self::assertResponseRedirects(self::QUEUE, 303);
        self::assertEmailCount(0);
        self::assertSame('submitted', $this->submissionStatus($venue));
        self::assertSame('unpublished', $this->venueStatus($venue));
        self::assertStringContainsString('Das hat nicht geklappt.', $this->client->followRedirect()->filter('.toast--error')->text());
    }

    public function test_a_failing_mail_flashes_the_warning(): void
    {
        $this->logInAs();
        $manager = PortalUserFactory::createOne(['email' => 'not-an-address']);

        $accepted = $this->waiting('Seehaus', $manager);
        $this->decide($accepted);

        self::assertSame('published', $this->venueStatus($accepted));
        self::assertStringContainsString('die E-Mail ging nicht raus', $this->client->followRedirect()->filter('.toast--error')->text());

        $rejected = $this->waiting('Berghof', $manager);
        $this->client->request('GET', $this->url($rejected, 'ablehnen'));
        $this->reject();

        self::assertSame('rejected', $this->submissionStatus($rejected));
        self::assertStringContainsString('die E-Mail ging nicht raus', $this->client->followRedirect()->filter('.toast--error')->text());
    }

    public function test_a_cms_publish_empties_the_queue(): void
    {
        $this->logInAs();
        $venue = $this->waiting();

        $crawler = $this->client->request('GET', '/admin/locations/'.$venue->number());
        $this->client->submit($crawler->filter('form[name="publish"]')->form());

        self::assertSame('published', $this->venueStatus($venue));
        self::assertSame('submitted', $this->submissionStatus($venue));
        $crawler = $this->client->request('GET', self::QUEUE);
        self::assertCount(0, $crawler->filter('#review-submissions form'));
        self::assertSelectorNotExists(self::BADGE);
    }

    public function test_delete_removes_the_location_and_both_portal_rows(): void
    {
        $this->logInAs();
        $manager = PortalUserFactory::createOne();
        $venue = $this->waiting('Seehaus', $manager);
        PortalVenueAccessFactory::new()->active()->create(['user' => $manager, 'venue' => $venue]);
        $venueId = $venue->id();

        $crawler = $this->client->request('GET', '/admin/locations/'.$venue->number());
        $this->client->submit($crawler->filter('#venue-delete form[name="delete"]')->form());

        self::assertResponseRedirects('/admin/locations');
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT count(*) FROM venues WHERE id = ?', [$venueId]));
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT count(*) FROM portal_submissions WHERE venue_id = ?', [$venueId]));
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT count(*) FROM portal_venue_access WHERE venue_id = ?', [$venueId]));
    }

    public function test_the_spam_link_leads_to_the_edit_page(): void
    {
        $this->logInAs();
        $venue = $this->waiting();

        $crawler = $this->client->request('GET', self::QUEUE);
        $link = $crawler->filter('#review-submissions .table__actions a')->reduce(static fn (Crawler $link): bool => 'Spam löschen' === $link->text());

        self::assertSame('/admin/locations/'.$venue->number(), $link->attr('href'));
    }

    public function test_a_manager_is_refused_on_the_staff_routes(): void
    {
        $manager = $this->createManager();
        $venue = $this->waiting('Seehaus', $manager);
        $this->logInAsManager($manager);

        foreach ([['GET', '/admin/pruefung?tab=neu'], ['GET', $this->url($venue, 'ablehnen')], ['POST', $this->url($venue, 'annehmen')]] as [$method, $url]) {
            $this->client->request($method, $url, 'POST' === $method ? ['_token' => self::SAME_SITE_TOKEN] : [], server: self::SAME_ORIGIN);

            self::assertResponseRedirects('/admin/login');
        }
        self::assertSame('submitted', $this->submissionStatus($venue));
    }

    /**
     * @return \ArrayObject<int, LocationAccepted>
     */
    private function recordAccepts(): \ArrayObject
    {
        /** @var \ArrayObject<int, LocationAccepted> $accepted */
        $accepted = new \ArrayObject();
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->addListener(LocationAccepted::class, static function (LocationAccepted $event) use ($accepted): void {
            $accepted->append($event);
        });

        return $accepted;
    }

    private function manager(string $firstName, string $lastName, string $email): PortalUser
    {
        return PortalUserFactory::createOne(['firstName' => $firstName, 'lastName' => $lastName, 'email' => $email]);
    }

    private function unpublished(string $name, bool $mainKind = false): Venue
    {
        $factory = $mainKind ? VenueFactory::new()->mainKind() : VenueFactory::new();

        return $factory->withoutLocation()->create(['name' => $name, 'status' => VenueStatus::Unpublished]);
    }

    /**
     * A location that can go online, waiting for staff. `submitted()` takes an account of its own, so the given manager
     * is written over it.
     */
    private function waiting(string $name = 'Seehaus', ?PortalUser $manager = null, bool $photo = true): Venue
    {
        $venue = $this->unpublished($name, mainKind: true);
        VenueTranslationFactory::createOne(['venue' => $venue, 'summary' => 'Ein Haus am See.']);
        if ($photo) {
            VenuePhotoFactory::createOne(['venue' => $venue]);
        }
        SubmissionFactory::new()->submitted()->create(['venue' => $venue]);
        if (null !== $manager) {
            $this->connection->executeStatement('UPDATE portal_submissions SET submitted_by = ? WHERE venue_id = ?', [$manager->id(), $venue->id()]);
        }

        return $venue;
    }

    /**
     * @param array<string, mixed> $attributes
     *
     * @return string the company's id
     */
    private function companyOf(Venue $venue, array $attributes = []): string
    {
        $company = CompanyFactory::createOne($attributes);
        $this->connection->update('crm_companies', ['venue_id' => $venue->id()], ['id' => $company->id()]);

        return $company->id();
    }

    private function decide(Venue $venue): void
    {
        $this->client->request('POST', $this->url($venue, 'annehmen'), ['_token' => self::SAME_SITE_TOKEN], server: self::SAME_ORIGIN);
    }

    /**
     * On the reject page, which the client has open.
     */
    private function reject(): void
    {
        $crawler = $this->client->getCrawler();
        $this->client->submit($crawler->filter('form[name="reject_submission"]')->form(), ['reject_submission[reason]' => self::REASON]);
    }

    private function url(Venue $venue, string $action): string
    {
        return '/admin/pruefung/neu/'.$venue->number().'/'.$action;
    }

    private function venueStatus(Venue $venue): mixed
    {
        return $this->connection->fetchOne('SELECT status FROM venues WHERE id = ?', [$venue->id()]);
    }

    private function submissionStatus(Venue $venue): mixed
    {
        return $this->connection->fetchOne('SELECT status FROM portal_submissions WHERE venue_id = ?', [$venue->id()]);
    }
}
