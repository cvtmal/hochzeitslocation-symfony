<?php

declare(strict_types=1);

namespace App\Story;

use App\Admin\Entity\AdminUser;
use App\Admin\Repository\AdminUserRepository;
use App\Crm\Command\ChangeInquiryStatus;
use App\Crm\Command\IngestInquiry;
use App\Crm\Command\LinkLocationManager;
use App\Crm\Command\RecordSelfSignup;
use App\Crm\Command\WinSelfSignup;
use App\Crm\CommandHandler\LinkLocationManagerHandler;
use App\Crm\CompanyStageSync;
use App\Crm\Entity\ActivityType;
use App\Crm\Entity\Company;
use App\Crm\Entity\Contact;
use App\Crm\Entity\Deal;
use App\Crm\Entity\DealOffer;
use App\Crm\Entity\DealStage;
use App\Crm\Repository\CompanyRepository;
use App\Crm\SignupLocation;
use App\Crm\ValueObject\CompanyOrigin;
use App\Crm\ValueObject\CompanyStage;
use App\Crm\ValueObject\InquiryStatus;
use App\Factory\ActivityFactory;
use App\Factory\CompanyFactory;
use App\Factory\ContactFactory;
use App\Factory\DealFactory;
use App\Factory\DealOfferFactory;
use App\Factory\EmailTemplateFactory;
use App\Factory\InquiryFactory;
use App\Factory\TaskFactory;
use App\Inquiries\Entity\Inquiry;
use App\Inquiries\ValueObject\Budget;
use App\Inquiries\ValueObject\MailStatus;
use App\Portal\Repository\PortalUserRepository;
use App\Portal\Repository\PortalVenueAccessRepository;
use App\Portal\ValueObject\PackagePrice;
use App\Venues\Entity\Venue;
use App\Venues\Repository\VenueRepository;
use App\Venues\ValueObject\Package;
use Symfony\Component\Messenger\MessageBusInterface;
use Zenstruck\Foundry\Story;

use function Zenstruck\Foundry\faker;

/**
 * Fictional CRM data for the dev back office (#27): 12 companies, 8 of them made from the first
 * demo venues (so the bootstrap button still has venues to work on), their contact rows (the first
 * venue company's first one a Location-Manager, #55), timeline entries and tasks of the dev admin, due today, overdue and later, 14 deals over every stage of
 * the pipeline (two of them, and a task due today on one, belong to the dev Mitarbeiter, #121), six inquiries on the linked venues for the inbox (#29), and two mail templates
 * (#30). One deal has an offer that was sent twice (#119); `OFFER_TOKEN` is public on purpose: it opens /angebot/{token} for
 * `make lighthouse`. Seeded, so every `make seed` on an empty CRM writes the same data; it skips when a
 * company exists, because `make seed` appends. The two sign-ups with an order of PortalStory come last (#131): one open
 * deal without a «Zuständig», «bestellt», and one won, whose task «Rechnung stellen» is everybody's; BillingStory writes
 * its draft.
 */
final class CrmStory extends Story
{
    public const string OFFER_TOKEN = 'demo-angebot-oeffentlich-und-kein-geheimnis';

    public const int LINKED_VENUES = 8;

    private const MANUAL_COMPANIES = ['Hochzeitswerk GmbH', 'Seeland Events AG', 'Alpenblick Hotels', 'Gastro Kollektiv'];
    /** A stage, and for a won deal its contract's end in days from today: one ended, one renewal due within 60 days, one running. */
    private const DEALS = [
        ['new', null], ['contacted', null], ['offer', null], ['offer', null], ['lost', null], ['won', 45], ['won', -30],
        ['offer', null], ['new', null], ['contacted', null], ['contacted', null], ['won', 240], ['lost', null], ['offer', null],
    ];
    /** By index in DEALS: an open task of the deal's owner and its due day, one overdue and one due today. */
    private const DEAL_TASKS = [
        1 => ['Offerte nachfassen', '-1 day'],
        3 => ['Antwort abwarten', 'today'],
    ];
    /** By index in DEALS: the deal with the offers, in the stage `offer`. */
    private const DEAL_WITH_OFFERS = 2;
    /** By index in DEALS: the won deal whose contract ends within 60 days. Its Eintrag has a paid package, so it renews, and gets a contact a notice can go to (#127). */
    private const DEAL_TO_RENEW = 5;
    /** The venue mail's outcome and the age in days, newest first. The last two end up `seen` and `done`, the others stay `new`. */
    private const INQUIRIES = [
        [MailStatus::Pending, 1], [MailStatus::Failed, 2], [MailStatus::Sent, 3], [MailStatus::Failed, 6], [MailStatus::Sent, 10], [MailStatus::Sent, 17],
    ];
    /** By index in INQUIRIES: the two with a Wunschtermin (days from today), a phone and a budget (#62); the other four have none of the three. */
    private const INQUIRY_EXTRAS = [
        0 => [240, '044 123 45 67', Budget::From120To200],
        2 => [410, '079 123 45 67', Budget::Open],
    ];
    /** Name, subject and Markdown, each template using all three merge fields. */
    private const EMAIL_TEMPLATES = [
        [
            'Verlängerung Tier',
            'Verlängerung des Eintrags von {venue.name}',
            "Guten Tag {contact.first_name}\n\n"
            ."Der Eintrag von {venue.name} läuft bald aus. Damit {location.name} ohne Unterbruch sichtbar bleibt, verlängern wir ihn gerne:\n\n"
            ."- gleiche Stufe, gleiche Leistungen\n"
            ."- neue Laufzeit von zwölf Monaten\n"
            ."- Rechnung nach Ihrer Zusage\n\n"
            ."Die Stufen im Überblick: [hochzeitslocation.ch](https://hochzeitslocation.ch)\n\n"
            .'Freundliche Grüsse',
        ],
        [
            'Fotos anfordern',
            'Neue Fotos für {venue.name}',
            "Guten Tag {contact.first_name}\n\n"
            ."Für den Eintrag von {venue.name} hätten wir gerne neue Bilder. Könnte {location.name} uns bis Ende Monat Folgendes senden?\n\n"
            ."- fünf bis zehn Fotos im Querformat\n"
            ."- ein Foto des Festsaals, gedeckt für ein Hochzeitsessen\n"
            ."- ein Foto der Aussenansicht\n\n"
            .'Herzlichen Dank und freundliche Grüsse',
        ],
    ];

    public function __construct(
        private readonly CompanyRepository $companies,
        private readonly VenueRepository $venues,
        private readonly AdminUserRepository $users,
        private readonly CompanyStageSync $stageSync,
        private readonly MessageBusInterface $commandBus,
        private readonly PortalUserRepository $managers,
        private readonly PortalVenueAccessRepository $accesses,
        private readonly SignupLocation $signupLocation,
    ) {
    }

    public function build(): void
    {
        if ($this->companies->count([]) > 0) {
            return;
        }
        $admin = $this->users->findOneByEmail(AdminStory::EMAIL)
            ?? throw new \LogicException('CrmStory needs the dev admin: load AdminStory first (AppStory does).');

        $faker = faker();
        $faker->seed(20261031);
        $stages = [CompanyStage::Customer, CompanyStage::Prospect, CompanyStage::Prospect, CompanyStage::FormerCustomer];
        $types = [ActivityType::NOTE, ActivityType::CALL, ActivityType::MEETING, ActivityType::EMAIL_LOGGED];
        $today = new \DateTimeImmutable('today');

        $companies = [];
        $venues = $this->venues->findBy([], ['number' => 'ASC'], self::LINKED_VENUES);
        foreach ($venues as $index => $venue) {
            $companies[] = CompanyFactory::new()
                ->inStage($stages[$index % \count($stages)])
                ->withVenue($venue)
                ->create([
                    'name' => $venue->name(),
                    'origin' => CompanyOrigin::Venue,
                    'owner' => 0 === $index % 3 ? null : $admin,
                ]);
        }
        foreach (self::MANUAL_COMPANIES as $index => $name) {
            $companies[] = CompanyFactory::new()->withDetails()->inStage($stages[($index + 1) % \count($stages)])->create(['name' => $name, 'owner' => $admin]);
        }

        foreach ($companies as $index => $company) {
            foreach (range(1, 1 + $index % 2) as $number) {
                $contact = ContactFactory::new()->withDetails();
                if (0 === $index && 1 === $number) {
                    $contact = $contact->afterInstantiate(static fn (Contact $manager) => $manager->changePosition(LinkLocationManagerHandler::MANAGER_POSITION));
                }
                $contact->create([
                    'company' => $company,
                    'email' => 0 === $index % 4 ? null : $faker->unique()->safeEmail(),
                ]);
            }

            foreach (range(0, $index % 4) as $entry) {
                ActivityFactory::new()->ofType($types[($index + $entry) % \count($types)])->onCompany($company)->create(['actor' => $admin]);
            }

            if (0 === $index % 2) {
                TaskFactory::createOne([
                    'assignee' => $admin,
                    'createdBy' => $admin,
                    'dueOn' => $today->modify(\sprintf('%+d days', ($index % 5) - 2)),
                    'company' => $company,
                ]);
            }
        }

        TaskFactory::new()->done($today->modify('-1 day')->setTime(16, 0))->create(['assignee' => $admin, 'createdBy' => $admin, 'dueOn' => $today->modify('-2 days')]);

        $this->offers($this->deals($companies, $venues, $today), $admin, $today);
        $this->inquiries($venues, $today);
        foreach (self::EMAIL_TEMPLATES as [$name, $subject, $body]) {
            EmailTemplateFactory::createOne(['name' => $name, 'subject' => $subject, 'bodyMarkdown' => $body]);
        }
        // Last, so that it moves no faker value of the rows above.
        ContactFactory::createOne([
            'company' => $companies[self::DEAL_TO_RENEW % \count($companies)],
            'firstName' => 'Nina',
            'lastName' => 'Keller',
            'email' => 'nina.keller@location.example',
        ]);
        $this->signups();
        $this->stageSync->syncAll();
    }

    /**
     * Through the commands the portal's events lead to, so the rows are those of a real sign-up. Without PortalStory
     * there is none.
     */
    private function signups(): void
    {
        foreach ([PortalStory::SUBMITTED_EMAIL => Package::Premium, PortalStory::ONLINE_EMAIL => Package::Standard] as $email => $package) {
            $user = $this->managers->findOneByEmail($email);
            $venue = null === $user ? null : $this->accesses->findOneBy(['user' => $user])?->venue();
            if (null === $user || null === $venue) {
                continue;
            }

            $companyId = $this->signupLocation->companyIdOf($venue->id(), $email);
            $this->commandBus->dispatch(new LinkLocationManager($venue->id(), $venue->name(), $email, $user->firstName(), $user->lastName(), $user->phone(), 'activity.location_submitted'));
            $price = PackagePrice::firstYear($package, new \DateTimeImmutable());
            $this->commandBus->dispatch(new RecordSelfSignup($companyId, $venue->id(), $package, $price, true));
            if (PortalStory::ONLINE_EMAIL === $email) {
                $this->commandBus->dispatch(new WinSelfSignup($companyId, $venue->id(), $package, $price));
            }
        }
    }

    /**
     * @param list<Company> $companies
     * @param list<Venue>   $venues    the first companies' venues, in the same order
     *
     * @return Deal the one with the offers
     */
    private function deals(array $companies, array $venues, \DateTimeImmutable $today): Deal
    {
        $faker = faker();
        $admin = $this->users->findOneByEmail(AdminStory::EMAIL);
        $editor = $this->users->findOneByEmail(AdminStory::EDITOR_EMAIL);
        $deals = [];

        foreach (self::DEALS as $index => [$stage, $contractEnd]) {
            $company = $index % \count($companies);
            /** @var Package|null $package */
            $package = $faker->randomElement([null, Package::Standard, Package::Premium]);
            if (self::DEAL_WITH_OFFERS === $index) {
                $package = Package::Premium;
            }
            $onVenue = ($venues[$company] ?? null)?->package();
            if (null !== $contractEnd && true === $onVenue?->isPaid()) {
                $package = $onVenue;
            }
            $open = DealStage::NEW === $stage && null === $package;
            $attributes = [
                'name' => ($package->name ?? 'Deal').' '.$today->format('Y'),
                'nameGenerated' => true,
                'company' => $companies[$company],
                'venue' => $venues[$company] ?? null,
                'package' => $package,
                // Drawn either way, so that the rest of the demo data stays the same.
                'amountRappen' => [$faker->numberBetween(1, 40) * 50000, null][(int) $open],
                'owner' => match (true) {
                    \in_array($index, [3, 9], true) => $editor,
                    0 === $index % 3 => null,
                    default => $admin,
                },
                'expectedCloseOn' => $today->modify(\sprintf('%+d days', 7 * ($index + 1))),
            ];
            $attributes['startedBy'] = $attributes['owner'];
            if (null !== $contractEnd) {
                $end = $today->modify(\sprintf('%+d days', $contractEnd));
                $attributes['contractEndOn'] = $end;
                $attributes['contractStartOn'] = $end->modify('-1 year +1 day');
            }

            $deals[] = $deal = DealFactory::new()->inStage($stage, $today->modify(\sprintf('-%d days', $index + 1))->setTime(10, 0))->create($attributes);
            if (isset(self::DEAL_TASKS[$index])) {
                [$title, $due] = self::DEAL_TASKS[$index];
                TaskFactory::createOne(['title' => $title, 'deal' => $deal, 'assignee' => $attributes['owner'], 'createdBy' => $attributes['owner'], 'dueOn' => $today->modify($due)]);
            }
        }

        return $deals[self::DEAL_WITH_OFFERS];
    }

    /** The first offer, replaced by the second a day later. */
    private function offers(Deal $deal, AdminUser $admin, \DateTimeImmutable $today): void
    {
        $again = $today->modify('-1 day')->setTime(9, 0);
        $offer = [
            'deal' => $deal,
            'package' => $deal->package(),
            'amountRappen' => $deal->amountRappen(),
            'sentBy' => $admin,
        ];

        DealOfferFactory::new()
            ->afterInstantiate(static fn (DealOffer $first) => $first->replace($again))
            ->create([...$offer, 'sentAt' => $again->modify('-1 day')]);
        DealOfferFactory::createOne([...$offer, 'sentAt' => $again, 'token' => self::OFFER_TOKEN]);
    }

    /**
     * Each goes through `IngestInquiry`, as a real one does, so the inbox and the timeline stay in step; a couple is no
     * contact (#55). A demo venue without an inquiry address can take no inquiry.
     *
     * @param list<Venue> $venues
     */
    private function inquiries(array $venues, \DateTimeImmutable $today): void
    {
        $addressed = array_values(array_filter($venues, static fn (Venue $venue): bool => null !== $venue->inquiryEmail()));

        $ids = [];
        foreach (self::INQUIRIES as $index => [$mail, $age]) {
            $at = $today->modify(\sprintf('-%d days', $age))->setTime(9 + $index, 0);
            $inquiry = InquiryFactory::new()
                ->afterInstantiate(static function (Inquiry $inquiry) use ($mail, $at): void {
                    if (MailStatus::Sent === $mail) {
                        $inquiry->recordVenueMailSent($inquiry->recipientEmail(), $at);
                        $inquiry->recordGuestMail(MailStatus::Sent, $at);
                    }
                    if (MailStatus::Failed === $mail) {
                        $inquiry->recordVenueMailFailed($at);
                        $inquiry->recordGuestMail(MailStatus::Skipped, $at);
                    }
                })
                ->create(['venue' => $addressed[$index % \count($addressed)], 'createdAt' => $at] + $this->inquiryExtras($index, $today));

            $this->commandBus->dispatch(new IngestInquiry($inquiry->id()));
            $ids[] = $inquiry->id();
        }

        $this->commandBus->dispatch(new ChangeInquiryStatus($ids[4], InquiryStatus::Seen));
        $this->commandBus->dispatch(new ChangeInquiryStatus($ids[5], InquiryStatus::Done));
    }

    /**
     * @return array{}|array{eventDate: \DateTimeImmutable, phone: string, budget: Budget}
     */
    private function inquiryExtras(int $index, \DateTimeImmutable $today): array
    {
        if (!isset(self::INQUIRY_EXTRAS[$index])) {
            return [];
        }

        [$daysAhead, $phone, $budget] = self::INQUIRY_EXTRAS[$index];

        return ['eventDate' => $today->modify(\sprintf('+%d days', $daysAhead)), 'phone' => $phone, 'budget' => $budget];
    }
}
