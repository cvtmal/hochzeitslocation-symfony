<?php

declare(strict_types=1);

namespace App\Story;

use App\Billing\Repository\BillingInvoiceRepository;
use App\Billing\ValueObject\CustomerDetails;
use App\Billing\ValueObject\InvoiceLineInput;
use App\Crm\Command\DraftSignupInvoice;
use App\Crm\Entity\Company;
use App\Crm\Entity\Deal;
use App\Crm\Repository\CompanyRepository;
use App\Crm\Repository\DealRepository;
use App\Factory\BillingCustomerFactory;
use App\Factory\BillingInvoiceFactory;
use Symfony\Component\Messenger\MessageBusInterface;
use Zenstruck\Foundry\Story;

/**
 * Twelve invented invoices of the last eleven months for the dev back office (#113): six paid in different months, one of
 * them today, one open from today, one overdue, one partly paid, one cancelled and written again for the same won deal,
 * and two drafts, one of them from a deal. The one of today and the payment of today keep «this month» filled, also on
 * the first day of a month (#114). The won sign-up of CrmStory gets its draft the way «Annehmen» writes it (#131).
 *
 * The references are no numbers, so the Bexio adapter refuses them without a request. Every Location with an issued
 * invoice is linked to a customer; those of the two drafts are not, so their transfer starts with the search.
 *
 * It skips when an invoice exists, because `make seed` appends, and when somebody has changed the CRM so far that it
 * lacks the deals or Locations below.
 */
final class BillingStory extends Story
{
    /** Without VAT; the two packages cost what /preise says. */
    private const int PREMIUM = 65000;
    private const int STANDARD = 25000;
    private const int BLOG_POST = 25000;

    /** Street, postcode, town: most demo Locations have no address of their own. */
    private const array ADDRESSES = [
        ['Seestrasse 12', '8002', 'Zürich'],
        ['Schlossweg 4', '3700', 'Spiez'],
        ['Rebbergstrasse 21', '8260', 'Stein am Rhein'],
        ['Dorfplatz 3', '6060', 'Sarnen'],
        ['Hauptstrasse 58', '4410', 'Liestal'],
        ['Kirchgasse 9', '7000', 'Chur'],
        ['Bahnhofstrasse 17', '6300', 'Zug'],
        ['Altstadt 30', '9000', 'St. Gallen'],
        ['Uferweg 6', '2502', 'Biel'],
    ];

    private \DateTimeImmutable $now;
    private \DateTimeImmutable $today;

    /** @var array<string, CustomerDetails> by the Location's id */
    private array $customers = [];

    private int $issued = 0;

    public function __construct(
        private readonly BillingInvoiceRepository $invoices,
        private readonly CompanyRepository $companies,
        private readonly DealRepository $deals,
        private readonly MessageBusInterface $commandBus,
    ) {
    }

    public function build(): void
    {
        if ($this->invoices->count([]) > 0) {
            return;
        }

        $allWon = $this->deals->findBy(['stage' => 'won'], ['contractEndOn' => 'DESC', 'id' => 'ASC']);
        // A won sign-up waits for its activation, so it has no term yet.
        $signup = array_find($allWon, static fn (Deal $deal): bool => null === $deal->contractEndOn());
        $won = \array_slice(array_values(array_filter($allWon, static fn (Deal $deal): bool => null !== $deal->contractEndOn())), 0, 2);
        $offered = $this->deals->findOneBy(['stage' => 'offer'], ['expectedCloseOn' => 'ASC', 'id' => 'ASC']);
        if (2 !== \count($won) || null === $offered) {
            return;
        }
        [$running, $earlier] = $won;
        $taken = [$running->company(), $earlier->company(), $offered->company()];
        $others = array_values(array_filter(
            $this->companies->findBy([], ['name' => 'ASC', 'id' => 'ASC']),
            // Who has just ordered has no older invoice.
            static fn (Company $company): bool => !\in_array($company, [...$taken, $signup?->company()], true) && PortalStory::SUBMITTED_NAME !== $company->name(),
        ));
        if (\count($others) < 6) {
            return;
        }

        $this->now = new \DateTimeImmutable();
        $this->today = new \DateTimeImmutable('today', new \DateTimeZone('Europe/Zurich'));
        foreach ([...$taken, ...\array_slice($others, 0, 6)] as $index => $company) {
            $this->customers[$company->id()] ??= $this->customer($company, $index);
        }

        $premium = new InvoiceLineInput('Paket Premium, zwölf Monate', 1, self::PREMIUM);
        $standard = new InvoiceLineInput('Paket Standard, zwölf Monate', 1, self::STANDARD);
        $loyal = new InvoiceLineInput('Paket Premium, zwölf Monate, 10 % Treuerabatt', 1, 58500);
        $blogPosts = new InvoiceLineInput('Blogbeitrag', 2, self::BLOG_POST);

        $this->paid($this->ofDeal($earlier), $earlier->company(), -318, -298);
        $this->paid($this->of('Paket Premium', $premium), $others[0], -262, -234);
        $this->paid($this->of('Paket Standard', $standard), $others[1], -201, -189);
        $this->issued($this->ofDeal($running), $running->company(), -124)->cancelled($this->at(-118))->create();
        $this->paid($this->ofDeal($running), $running->company(), -118, -91);
        $this->paid($this->of('Paket Premium', $loyal), $others[2], -75, -54);
        $this->issued($this->of('Paket Premium mit Blogbeiträgen', $premium, $blogPosts), $others[3], -48)->create();
        $this->issued($this->of('Paket Premium', $premium), $others[0], -24)->paid($this->day(-6), 35000, $this->at(-6))->create();
        $this->paid($this->of('Paket Premium', $premium), $others[4], -19, 0);
        $this->issued($this->of('Paket Standard mit Blogbeiträgen', $standard, $blogPosts), $others[1], 0)->create();

        $this->written($this->ofDeal($offered), $offered->company(), -3)->create();
        $this->written($this->of('Paket Premium', $premium), $others[5], -1)->create();
        if (null !== $signup) {
            $this->commandBus->dispatch(new DraftSignupInvoice($signup->id()));
        }
    }

    private function of(string $title, InvoiceLineInput ...$lines): BillingInvoiceFactory
    {
        return BillingInvoiceFactory::new(['title' => $title])->withLines(array_values($lines));
    }

    private function ofDeal(Deal $deal): BillingInvoiceFactory
    {
        $title = null === $deal->package() ? $deal->name() : 'Paket '.$deal->package()->name;
        $start = $deal->contractStartOn();
        $end = $deal->contractEndOn();
        $period = null === $start || null === $end ? '' : \sprintf(', Laufzeit %s bis %s', $start->format('d.m.Y'), $end->format('d.m.Y'));

        return $this->of($title, new InvoiceLineInput($title.$period, 1, $deal->amountRappen() ?? self::PREMIUM))->with(['dealId' => $deal->id()]);
    }

    /**
     * @param int $day counted from today, as every day below
     */
    private function written(BillingInvoiceFactory $invoice, Company $company, int $day): BillingInvoiceFactory
    {
        return $invoice->with([
            'companyId' => $company->id(),
            'customer' => $this->customers[$company->id()],
            'issuedOn' => $this->day($day),
            'dueOn' => $this->day($day + 30),
            'now' => $this->at($day),
        ]);
    }

    private function issued(BillingInvoiceFactory $invoice, Company $company, int $day): BillingInvoiceFactory
    {
        ++$this->issued;
        BillingCustomerFactory::repository()->findOneBy(['companyId' => $company->id()])
            ?? BillingCustomerFactory::createOne(['companyId' => $company->id(), 'reference' => 'demo-kunde-'.$this->issued, 'now' => $this->at($day)]);

        return $this->written($invoice, $company, $day)
            ->issued('demo-'.$this->issued, \sprintf('RE-%05d', $this->issued), $this->at($day))
            ->sent((string) $this->customers[$company->id()]->email, $this->at($day));
    }

    private function paid(BillingInvoiceFactory $invoice, Company $company, int $day, int $paidOn): void
    {
        $this->issued($invoice, $company, $day)->paid($this->day($paidOn), at: $this->at($paidOn))->create();
    }

    private function customer(Company $company, int $index): CustomerDetails
    {
        return new CustomerDetails(
            $company->legalName() ?? $company->name(),
            ...self::ADDRESSES[$index],
            email: $company->email() ?? \sprintf('rechnung%d@example.ch', $index + 1),
        );
    }

    private function day(int $day): \DateTimeImmutable
    {
        return $this->today->modify(\sprintf('%+d days', $day));
    }

    /**
     * Ten in the morning of a day, but never later than now: the seed may run at night.
     */
    private function at(int $day): \DateTimeImmutable
    {
        return min($this->now, $this->day($day)->setTime(10, 0));
    }
}
