<?php

declare(strict_types=1);

namespace App\Tests\Application\Cms;

use App\Admin\ValueObject\AdminRole;
use App\Factory\AdminUserFactory;
use App\Tests\Support\Admin\AdminSession;
use App\Tests\Support\Http\RecordingHttpCachePurger;
use App\Tests\Support\Venues\DetailVenues;
use App\Venues\Command\ChangeVenuePackage;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\Award;
use App\Venues\ValueObject\Package;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Zenstruck\Foundry\Test\Factories;

/**
 * The card "Paket" (#65, D5, G15): staff set what the venue bought and the award they gave it. A change is audited
 * and shows in the Verlauf; a change to a paid package also writes the CRM's "Rechnung stellen", due the same day.
 * An award on its own, a return to Gratis and an unchanged save write no task, and the unchanged save no audit row.
 */
final class VenuePackageCardTest extends WebTestCase
{
    use AdminSession;
    use ClockSensitiveTrait;
    use Factories;

    public function test_the_card_shows_the_package_and_the_award_of_the_venue(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = $this->venue(Package::Standard, Award::Empfehlung);

        $crawler = $this->editor($venue);

        self::assertSame('Paket', $crawler->filter('#venue-card-package')->text());
        self::assertStringContainsString('Das Paket bestimmt, was die öffentliche Seite des Eintrags zeigt.', $crawler->filter('#paket')->text());
        self::assertSame(['Gratis', 'Standard', 'Premium'], $crawler->filter('#venue_package_package option')->each(static fn (Crawler $option): string => $option->text()));
        self::assertSame('standard', $crawler->filter('#venue_package_package option[selected]')->attr('value'));
        self::assertSame(['Keine Auszeichnung', 'Experten-Tipp', 'Beliebte Location'], $crawler->filter('#venue_package_award option')->each(static fn (Crawler $option): string => $option->text()));
        self::assertSame('empfehlung', $crawler->filter('#venue_package_award option[selected]')->attr('value'));
        self::assertSame(['Standard', 'Experten-Tipp', 'Publiziert'], $crawler->filter('.record-header__title .pill')->each(static fn (Crawler $pill): string => $pill->text()));
    }

    public function test_standard_on_a_gratis_venue_is_stored_audited_and_writes_the_invoice_task_due_today(): void
    {
        self::mockTime('2026-11-30 23:30:00 UTC');
        $this->logInAs(AdminRole::Editor);
        $admin = AdminUserFactory::createOne(['role' => AdminRole::Admin]);
        $venue = $this->venue();

        $this->save($venue, ['package' => 'standard']);

        self::assertResponseRedirects($this->url($venue).'#paket');
        $row = $this->connection->fetchAssociative('SELECT package, award, package_rank, cms_edited_at IS NOT NULL AS cms_edited FROM venues WHERE id = ?', [$venue->id()]);
        self::assertSame(['package' => 'standard', 'award' => null, 'package_rank' => 2, 'cms_edited' => true], $row);
        self::assertSame([$venue->number()], $this->purger()->venues);
        self::assertSame(1, $this->purger()->listings);
        // assertEquals: jsonb returns the keys in its own order.
        self::assertEquals(
            [['command' => ChangeVenuePackage::class, 'changes' => ['changed' => ['package', 'award', 'granted'], 'package' => 'standard', 'award' => null, 'granted' => false]]],
            $this->auditRows($venue),
        );
        // Due the same day by Zurich's calendar, on the company the listener made for the venue.
        self::assertSame(
            [['title' => 'Rechnung stellen', 'due_on' => '2026-12-01', 'assignee_id' => $admin->id()]],
            $this->connection->fetchAllAssociative('SELECT t.title, t.due_on, t.assignee_id FROM crm_tasks t JOIN crm_companies c ON c.id = t.company_id WHERE c.venue_id = ?', [$venue->id()]),
        );

        $crawler = $this->client->followRedirect();
        self::assertSame('«Paket» gespeichert.', $crawler->filter('.toast')->text());
        self::assertSame('standard', $crawler->filter('#venue_package_package option[selected]')->attr('value'));
        self::assertStringContainsString('hat das Paket geändert', $crawler->filter('section[aria-labelledby="venue-history"]')->text());
    }

    public function test_an_award_on_its_own_is_audited_and_writes_no_task(): void
    {
        $this->logInAs(AdminRole::Editor);
        AdminUserFactory::createOne(['role' => AdminRole::Admin]);
        $venue = $this->venue(Package::Standard);

        $this->save($venue, ['award' => 'beliebte_location']);

        self::assertResponseRedirects($this->url($venue).'#paket');
        self::assertSame(['package' => 'standard', 'award' => 'beliebte_location'], $this->connection->fetchAssociative('SELECT package, award FROM venues WHERE id = ?', [$venue->id()]));
        self::assertEquals(
            [['command' => ChangeVenuePackage::class, 'changes' => ['changed' => ['package', 'award', 'granted'], 'package' => 'standard', 'award' => 'beliebte_location', 'granted' => false]]],
            $this->auditRows($venue),
        );
        self::assertSame(0, $this->invoiceTasks());
    }

    public function test_standard_to_premium_writes_a_second_task(): void
    {
        $this->logInAs(AdminRole::Editor);
        AdminUserFactory::createOne(['role' => AdminRole::Admin]);
        $venue = $this->venue();

        $this->save($venue, ['package' => 'standard']);
        self::assertSame(1, $this->invoiceTasks());

        $this->save($venue, ['package' => 'premium']);

        self::assertResponseRedirects($this->url($venue).'#paket');
        self::assertSame('premium', $this->connection->fetchOne('SELECT package FROM venues WHERE id = ?', [$venue->id()]));
        self::assertSame(2, $this->invoiceTasks());
        self::assertCount(2, $this->auditRows($venue));
    }

    public function test_a_return_to_gratis_is_audited_and_writes_no_task(): void
    {
        $this->logInAs(AdminRole::Editor);
        AdminUserFactory::createOne(['role' => AdminRole::Admin]);
        $venue = $this->venue(Package::Premium, Award::Empfehlung);

        $this->save($venue, ['package' => 'free', 'award' => '']);

        self::assertResponseRedirects($this->url($venue).'#paket');
        self::assertSame(['package' => 'free', 'award' => null], $this->connection->fetchAssociative('SELECT package, award FROM venues WHERE id = ?', [$venue->id()]));
        self::assertCount(1, $this->auditRows($venue));
        self::assertSame(0, $this->invoiceTasks());
    }

    public function test_an_unchanged_save_writes_no_audit_entry_and_no_task(): void
    {
        $this->logInAs(AdminRole::Editor);
        AdminUserFactory::createOne(['role' => AdminRole::Admin]);
        $venue = $this->venue(Package::Premium, Award::BeliebteLocation);
        $before = $this->connection->fetchAssociative('SELECT package, award, updated_at, cms_edited_at FROM venues WHERE id = ?', [$venue->id()]);

        $this->save($venue, []);

        self::assertResponseRedirects($this->url($venue).'#paket');
        self::assertSame($before, $this->connection->fetchAssociative('SELECT package, award, updated_at, cms_edited_at FROM venues WHERE id = ?', [$venue->id()]));
        self::assertSame([], $this->auditRows($venue));
        self::assertSame(0, $this->invoiceTasks());
        self::assertSame([], $this->purger()->venues);
        self::assertSame('Keine Änderungen in «Paket».', $this->client->followRedirect()->filter('.toast')->text());
    }

    /**
     * Issue #23: a package the venue was given is stored with its flag, audited, and writes no invoice task.
     */
    public function test_a_granted_premium_is_stored_and_writes_no_task(): void
    {
        $this->logInAs(AdminRole::Editor);
        AdminUserFactory::createOne(['role' => AdminRole::Admin]);
        $venue = $this->venue();

        $crawler = $this->editor($venue);
        self::assertSame('Vorläufig zugeteilt (nicht bezahlt)', $crawler->filter('label[for="venue_package_granted"]')->text());
        self::assertNull($crawler->filter('#venue_package_granted')->attr('checked'));

        $this->save($venue, ['package' => 'premium', 'granted' => '1']);

        self::assertResponseRedirects($this->url($venue).'#paket');
        self::assertSame(
            ['package' => 'premium', 'package_granted' => true, 'package_rank' => 1],
            $this->connection->fetchAssociative('SELECT package, package_granted, package_rank FROM venues WHERE id = ?', [$venue->id()]),
        );
        self::assertEquals(
            [['command' => ChangeVenuePackage::class, 'changes' => ['changed' => ['package', 'award', 'granted'], 'package' => 'premium', 'award' => null, 'granted' => true]]],
            $this->auditRows($venue),
        );
        self::assertSame(0, $this->invoiceTasks());
        self::assertSame('checked', $this->client->followRedirect()->filter('#venue_package_granted')->attr('checked'));
    }

    /**
     * G15: the tick taken away makes the same package a bought one, and the invoice is due.
     */
    public function test_a_granted_package_that_becomes_a_bought_one_writes_the_invoice_task(): void
    {
        $this->logInAs(AdminRole::Editor);
        AdminUserFactory::createOne(['role' => AdminRole::Admin]);
        $venue = $this->venue();
        $this->save($venue, ['package' => 'premium', 'granted' => '1']);
        self::assertSame(0, $this->invoiceTasks());

        $form = $this->editor($venue)->filter('form[name="venue_package"]')->form();
        $tick = $form['venue_package[granted]'];
        self::assertInstanceOf(ChoiceFormField::class, $tick);
        $tick->untick();
        $this->client->submit($form);

        self::assertResponseRedirects($this->url($venue).'#paket');
        self::assertSame(
            ['package' => 'premium', 'package_granted' => false],
            $this->connection->fetchAssociative('SELECT package, package_granted FROM venues WHERE id = ?', [$venue->id()]),
        );
        self::assertSame(1, $this->invoiceTasks());
    }

    public function test_gratis_cannot_be_granted(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = $this->venue();

        $this->save($venue, ['granted' => '1']);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Gratis lässt sich nicht zuteilen.', $this->client->getCrawler()->filter('#paket')->text());
        self::assertFalse($this->connection->fetchOne('SELECT package_granted FROM venues WHERE id = ?', [$venue->id()]));
        self::assertSame([], $this->auditRows($venue));
    }

    public function test_an_unknown_package_is_a_422_on_the_card(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = $this->venue();

        $form = $this->editor($venue)->filter('form[name="venue_package"]')->form();
        $crawler = $this->client->request('POST', $form->getUri(), array_replace_recursive($form->getPhpValues(), ['venue_package' => ['package' => 'gold']]));

        self::assertResponseStatusCodeSame(422);
        self::assertSame('true', $crawler->filter('#venue_package_package')->attr('aria-invalid'));
        self::assertSame('free', $this->connection->fetchOne('SELECT package FROM venues WHERE id = ?', [$venue->id()]));
        self::assertSame([], $this->auditRows($venue));
    }

    public function test_the_card_is_for_staff_only(): void
    {
        $venue = $this->venue();

        $this->client->request('POST', $this->url($venue).'/paket');

        self::assertResponseRedirects('/admin/login');
    }

    private function venue(Package $package = Package::Free, ?Award $award = null): Venue
    {
        $venue = DetailVenues::inCantonOnly();
        if (Package::Free !== $package || null !== $award) {
            $venue->changePackage($package, $award);
            $em = self::getContainer()->get(EntityManagerInterface::class);
            self::assertInstanceOf(EntityManagerInterface::class, $em);
            $em->flush();
        }

        return $venue;
    }

    private function url(Venue $venue): string
    {
        return '/admin/locations/'.$venue->number();
    }

    private function editor(Venue $venue): Crawler
    {
        $crawler = $this->client->request('GET', $this->url($venue));
        self::assertResponseIsSuccessful();

        return $crawler;
    }

    /**
     * @param array<string, string> $fields
     */
    private function save(Venue $venue, array $fields): void
    {
        $values = [];
        foreach ($fields as $field => $value) {
            $values['venue_package['.$field.']'] = $value;
        }

        $this->client->submit($this->editor($venue)->filter('form[name="venue_package"]')->form(), $values);
    }

    /**
     * @return list<array{command: string, changes: mixed}>
     */
    private function auditRows(Venue $venue): array
    {
        $rows = [];
        foreach ($this->connection->fetchAllAssociative("SELECT command, changes FROM admin_audit_log WHERE subject_type = 'venue' AND subject_id = ? ORDER BY created_at, id", [(string) $venue->number()]) as $row) {
            $rows[] = ['command' => (string) $row['command'], 'changes' => json_decode((string) $row['changes'], true)];
        }

        return $rows;
    }

    private function invoiceTasks(): int
    {
        return (int) $this->connection->fetchOne("SELECT COUNT(*) FROM crm_tasks WHERE title = 'Rechnung stellen'");
    }

    private function purger(): RecordingHttpCachePurger
    {
        $purger = self::getContainer()->get(RecordingHttpCachePurger::class);
        self::assertInstanceOf(RecordingHttpCachePurger::class, $purger);

        return $purger;
    }
}
