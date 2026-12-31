<?php

declare(strict_types=1);

namespace App\Tests\Application\Portal;

use App\Factory\PortalVenueAccessFactory;
use App\Factory\SubmissionFactory;
use App\Factory\VenueFactory;
use App\Portal\Entity\PortalUser;
use App\Tests\Support\Portal\PortalSession;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\VenueStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Test\Factories;

/**
 * The addresses of the wizard the entry flow replaced (#104): bookmarks and sent mails still name them. Who may follow
 * them is `LocationRoutesAccessTest`'s.
 */
final class OldEntryUrlTest extends WebTestCase
{
    use Factories;
    use PortalSession;

    public function test_a_new_location_starts_in_the_entry_flow(): void
    {
        $this->logInAsManager();

        $this->client->request('GET', '/konto/locations/neu');

        self::assertResponseRedirects('/konto/eintragen', Response::HTTP_FOUND);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function oldAddresses(): iterable
    {
        yield 'without a step' => [''];
        foreach (['texte', 'ausstattung', 'hochzeit', 'fotos', 'kontakt', 'pruefen'] as $step) {
            yield $step => ['/'.$step];
        }
    }

    #[DataProvider('oldAddresses')]
    public function test_an_old_address_leads_to_the_entry(string $suffix): void
    {
        $venue = $this->location($this->logInAsManager());
        SubmissionFactory::createOne(['venue' => $venue]);

        $this->client->request('GET', $this->path($venue).'/einrichten'.$suffix);

        self::assertResponseRedirects($this->path($venue).'/eintragen', Response::HTTP_FOUND);
    }

    public function test_an_unknown_step_is_not_found(): void
    {
        $venue = $this->location($this->logInAsManager());

        $this->client->request('GET', $this->path($venue).'/einrichten/nirgendwo');

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function test_an_old_form_is_not_taken(): void
    {
        $venue = $this->location($this->logInAsManager());

        foreach (['/konto/locations/neu', $this->path($venue).'/einrichten/texte'] as $url) {
            $this->client->request('POST', $url);

            self::assertResponseStatusCodeSame(Response::HTTP_METHOD_NOT_ALLOWED, $url);
        }
    }

    /** The mail of a rejection named `pruefen` until #104. */
    public function test_the_link_of_an_old_rejection_mail_ends_on_the_overview(): void
    {
        $venue = $this->location($this->logInAsManager());
        SubmissionFactory::new()->rejected()->create(['venue' => $venue]);

        $this->client->request('GET', $this->path($venue).'/einrichten/pruefen');
        $this->client->followRedirect();
        self::assertResponseRedirects($this->path($venue).'/eintragen/uebersicht', Response::HTTP_FOUND);
        $page = $this->client->followRedirect();

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Die Angaben reichen nicht aus.', $page->filter('main')->text());
    }

    private function location(PortalUser $manager): Venue
    {
        $venue = VenueFactory::new()->withoutLocation()->create(['status' => VenueStatus::Unpublished]);
        PortalVenueAccessFactory::new()->active()->create(['user' => $manager, 'venue' => $venue]);

        return $venue;
    }

    private function path(Venue $venue): string
    {
        return '/konto/locations/'.$venue->number();
    }
}
