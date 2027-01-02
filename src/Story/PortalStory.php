<?php

declare(strict_types=1);

namespace App\Story;

use App\Admin\Entity\AdminUser;
use App\Admin\Repository\AdminUserRepository;
use App\Factory\PortalUserFactory;
use App\Factory\PortalVenueAccessFactory;
use App\Factory\SubmissionFactory;
use App\Factory\VenueFactory;
use App\Portal\Entity\EntryDraft;
use App\Portal\Entity\PortalUser;
use App\Portal\Entity\Submission;
use App\Portal\Repository\PortalUserRepository;
use App\Portal\Security\PortalPasswordHasher;
use App\Portal\ValueObject\EntryScreen;
use App\Venues\Entity\Venue;
use App\Venues\Repository\VenueRepository;
use App\Venues\ValueObject\Package;
use App\Venues\ValueObject\VenueStatus;
use Zenstruck\Foundry\Story;

use function Zenstruck\Foundry\Persistence\flush_after;
use function Zenstruck\Foundry\Persistence\persist;

/**
 * The dev manager, with credentials that are public on purpose, as AdminStory's, and one more account per state of
 * «Konten» (#131): the manager has no Location yet, and the five others, who cannot log in, have the other five states.
 * CrmStory writes the orders of the submitted and of the online one. Idempotent.
 */
final class PortalStory extends Story
{
    public const string EMAIL = 'manager@hochzeitslocation.test';
    public const string PASSWORD = 'manager-dev-password';
    public const string SUBMITTED_EMAIL = 'eingereicht@hochzeitslocation.test';
    public const string SUBMITTED_NAME = 'Gasthof Zelgli';
    public const string ONLINE_EMAIL = 'online@hochzeitslocation.test';

    private const string SOURCE = 'news-januar';

    public function __construct(
        private readonly PortalUserRepository $users,
        private readonly PortalPasswordHasher $hasher,
        private readonly AdminUserRepository $admins,
        private readonly VenueRepository $venues,
    ) {
    }

    public function build(): void
    {
        if (null !== $this->users->findOneByEmail(self::EMAIL)) {
            return;
        }

        PortalUserFactory::createOne([
            'email' => self::EMAIL,
            'firstName' => 'Mara',
            'lastName' => 'Manager',
            'passwordHash' => $this->hasher->hash(self::PASSWORD),
        ]);

        $admin = $this->admins->findOneByEmail(AdminStory::EMAIL);
        // The first demo venue CrmStory gives no Location to and nobody has paid for.
        $online = $this->venues->findBy(['status' => VenueStatus::Published, 'package' => Package::Free], ['number' => 'ASC'], 1, CrmStory::LINKED_VENUES)[0] ?? null;
        if (null !== $admin && null !== $online) {
            $this->signups($admin, $online);
        }
    }

    private function signups(AdminUser $admin, Venue $online): void
    {
        $now = new \DateTimeImmutable();

        self::account(PortalUserFactory::new()->unconfirmed(), 'unbestaetigt@hochzeitslocation.test', 'Urs', 'Unbestätigt', self::SOURCE, Package::Standard);

        $started = self::account(PortalUserFactory::new(), 'angefangen@hochzeitslocation.test', 'Anna', 'Angefangen', self::SOURCE, Package::Premium);
        $draft = persist(EntryDraft::class, ['user' => $started, 'now' => $now->modify('-3 days')]);
        flush_after(static fn () => $draft->save(['kind' => 'hall', 'name' => 'Waldhaus Lindenegg'], EntryScreen::Address, $now->modify('-3 days')));

        $submitted = self::account(PortalUserFactory::new(), self::SUBMITTED_EMAIL, 'Emil', 'Eingereicht', self::SOURCE, Package::Premium);
        $this->location($submitted, self::entered(self::SUBMITTED_NAME), static function (Submission $submission) use ($submitted, $now): void {
            $submission->rememberPackage(Package::Premium);
            $submission->submit($submitted, $now->modify('-1 day'));
        });

        $rejected = self::account(PortalUserFactory::new(), 'abgelehnt@hochzeitslocation.test', 'Rita', 'Abgelehnt', null, null);
        $this->location($rejected, self::entered('Scheune Zumstein'), static function (Submission $submission) use ($rejected, $admin, $now): void {
            $submission->submit($rejected, $now->modify('-6 days'));
            $submission->reject($admin, 'Die Fotos zeigen die Location nicht.', $now->modify('-5 days'));
        });

        $accepted = self::account(PortalUserFactory::new(), self::ONLINE_EMAIL, 'Olga', 'Online', 'partner', Package::Standard);
        $this->location($accepted, $online, static function (Submission $submission) use ($accepted, $admin, $now): void {
            $submission->submit($accepted, $now->modify('-4 days'));
            $submission->accept($admin, $now->modify('-2 days'));
        });
    }

    private static function account(PortalUserFactory $factory, string $email, string $firstName, string $lastName, ?string $source, ?Package $package): PortalUser
    {
        return $factory
            ->afterInstantiate(static fn (PortalUser $user) => $user->rememberSignup($source, $package))
            ->create(['email' => $email, 'firstName' => $firstName, 'lastName' => $lastName]);
    }

    private static function entered(string $name): Venue
    {
        return VenueFactory::createOne(['name' => $name, 'status' => VenueStatus::Unpublished]);
    }

    /**
     * @param \Closure(Submission): void $review
     */
    private function location(PortalUser $user, Venue $venue, \Closure $review): void
    {
        // What the order screen asks for, so that the invoice has an address.
        flush_after(static fn () => $venue->changeBilling($venue->name().' AG', 'Dorfstrasse 5, 8000 Zürich'));
        PortalVenueAccessFactory::new()->active()->create(['user' => $user, 'venue' => $venue]);
        SubmissionFactory::new()->afterInstantiate($review)->create(['venue' => $venue]);
    }
}
