<?php

declare(strict_types=1);

namespace App\Crm\CommandHandler;

use App\Billing\Command\SaveInvoice;
use App\Billing\Extension\CustomerDirectory;
use App\Billing\ReadModel\InvoiceListQuery;
use App\Billing\ValueObject\InvoicePrefill;
use App\Billing\ValueObject\InvoiceStatus;
use App\Crm\Command\DraftSignupInvoice;
use App\Crm\Entity\Deal;
use App\Crm\NotifyEverybody;
use App\Crm\Repository\CompanyRepository;
use App\Crm\Repository\DealRepository;
use App\Portal\ValueObject\PackagePrice;
use App\Shared\Messenger\CommandHandlerInterface;
use App\Shared\Translation\EnabledLocale;
use App\Shared\Uid\EntityId;
use App\Shared\ValueObject\Chf;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * One draft per deal: an invoice that is not cancelled is enough. Without a full address it writes nothing, and the
 * task «Rechnung stellen» still opens the prefilled form. No call of the billing system: a draft is ours alone.
 */
final class DraftSignupInvoiceHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly CompanyRepository $companies,
        private readonly DealRepository $deals,
        private readonly CustomerDirectory $customers,
        private readonly InvoiceListQuery $invoices,
        private readonly NotifyEverybody $notifyEverybody,
        private readonly MessageBusInterface $commandBus,
        private readonly UrlGeneratorInterface $urls,
        private readonly ClockInterface $clock,
        private readonly TranslatorInterface $translator,
        private readonly EnabledLocale $locales,
    ) {
    }

    public function __invoke(DraftSignupInvoice $command): void
    {
        $company = $this->companies->lock($this->deals->companyIdOf($command->dealId));
        $deal = $this->deals->lock($command->dealId);
        foreach ($this->invoices->ofDeal($deal->id()) as $invoice) {
            if (InvoiceStatus::Cancelled !== $invoice->status) {
                return;
            }
        }

        $prefill = $this->prefill($deal);
        if (null === $prefill || !$prefill->isComplete()) {
            return;
        }

        $this->commandBus->dispatch(SaveInvoice::draft(EntityId::generate(), $prefill, $this->clock->now()));
        ($this->notifyEverybody)(
            $this->translator->trans('signup.notification.draft', ['company' => $company->name()], 'crm', $this->locales->default()),
            // Not the invoice: a «Mitarbeiter» may not open it (S33).
            $this->urls->generate('admin_crm_deals_show', ['id' => $deal->id()]),
        );
    }

    /**
     * What the form would start with, but for the name, which is the one the order was made in, and the line of a
     * founding price.
     */
    private function prefill(Deal $deal): ?InvoicePrefill
    {
        $prefill = $this->customers->forDeal($deal->id());
        if (null === $prefill) {
            return null;
        }

        $package = $deal->package();
        $amount = $deal->amountRappen();
        $line = $prefill->lineText;
        if (null !== $package && null !== $amount && PackagePrice::isFounding($package, $amount)) {
            $locale = $this->locales->default();
            $line = $this->translator->trans('deal.invoice.line_founding', [
                'package' => $package->trans($this->translator, $locale),
                'price' => Chf::display(PackagePrice::regular($package)),
            ], 'crm', $locale);
        }

        return new InvoicePrefill(
            $prefill->companyId,
            $prefill->dealId,
            $deal->venue()?->legalName() ?? $prefill->name,
            $prefill->street,
            $prefill->postcode,
            $prefill->city,
            $prefill->email,
            $prefill->title,
            $line,
            $prefill->unitPriceRappen,
        );
    }
}
