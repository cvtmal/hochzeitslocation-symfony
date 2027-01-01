<?php

declare(strict_types=1);

namespace App\Crm\Extension;

use App\Billing\Extension\CustomerDirectory;
use App\Billing\ValueObject\InvoicePrefill;
use App\Crm\ReadModel\InvoicePrefillFacts;
use App\Crm\ReadModel\InvoicePrefillQuery;
use App\Crm\ValueObject\PostalAddress;
use App\Shared\Twig\SwissFormatExtension;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The customer of a new invoice is a Location (S35). Its billing details are spread over the Location and its Eintrag,
 * so each one comes from the first source that has it; for a deal the first source is what the venue filled in when it
 * confirmed the offer (S39). Staff see the result in the form before anything is saved.
 */
final readonly class InvoiceCustomerDirectory implements CustomerDirectory
{
    /** The columns of `billing_invoices` and `billing_invoice_lines`. */
    private const int NAME_LENGTH = 200;
    private const int STREET_LENGTH = 150;
    private const int CITY_LENGTH = 100;
    private const int TITLE_LENGTH = 80;
    private const int LINE_LENGTH = 1000;

    public function __construct(
        private InvoicePrefillQuery $query,
        private UrlGeneratorInterface $urls,
        private TranslatorInterface $translator,
        private SwissFormatExtension $format,
    ) {
    }

    public function forCompany(string $companyId): ?InvoicePrefill
    {
        $facts = $this->query->company($companyId);

        return null === $facts ? null : $this->prefill($facts, '', null);
    }

    public function forDeal(string $dealId): ?InvoicePrefill
    {
        $facts = $this->query->deal($dealId);
        if (null === $facts) {
            return null;
        }
        // The name of a deal is internal, so staff write the title themselves and change the line before they save.
        if (null === $facts->dealPackage) {
            return $this->prefill($facts, '', $facts->dealName);
        }

        $package = $facts->dealPackage->trans($this->translator);

        return $this->prefill(
            $facts,
            $this->translator->trans('deal.invoice.title', ['package' => $package], 'crm'),
            $this->translator->trans('deal.invoice.line', ['package' => $package] + $this->period($facts), 'crm'),
        );
    }

    public function lookupUrl(): string
    {
        return $this->urls->generate('admin_api_crm_companies');
    }

    private function prefill(InvoicePrefillFacts $facts, string $title, ?string $lineText): InvoicePrefill
    {
        [$street, $postcode, $city] = self::address($facts);

        return new InvoicePrefill(
            $facts->companyId,
            $facts->dealId,
            self::cut($facts->offerCompany ?? $facts->companyLegalName ?? $facts->venueLegalName ?? $facts->companyName, self::NAME_LENGTH),
            self::cut($facts->offerStreet ?? $street, self::STREET_LENGTH),
            $facts->offerPostcode ?? $postcode,
            self::cut($facts->offerTown ?? $city, self::CITY_LENGTH),
            $facts->offerEmail ?? $facts->companyEmail ?? $facts->contactEmail,
            self::cut($title, self::TITLE_LENGTH),
            null === $lineText ? null : self::cut($lineText, self::LINE_LENGTH),
            $facts->dealAmountRappen,
        );
    }

    /**
     * @return array{string, string, string} street, postcode, city
     */
    private static function address(InvoicePrefillFacts $facts): array
    {
        $texts = array_filter([$facts->venueBillingAddress, $facts->companyAddress], \is_string(...));
        foreach ($texts as $text) {
            $address = PostalAddress::parse($text);
            if (null !== $address) {
                return [$address->street, $address->postcode, $address->city];
            }
        }

        $venueIsComplete = null !== $facts->venueStreet && null !== $facts->venueZip && null !== $facts->venueTown;
        if ([] !== $texts && !$venueIsComplete) {
            return [PostalAddress::oneLine(reset($texts)), '', ''];
        }

        return [$facts->venueStreet ?? '', $facts->venueZip ?? '', $facts->venueTown ?? ''];
    }

    /**
     * @return array{period: string, start: string, end: string}
     */
    private function period(InvoicePrefillFacts $facts): array
    {
        $start = $facts->dealContractStartOn;
        $end = $facts->dealContractEndOn;

        return [
            'period' => match (true) {
                null !== $start && null !== $end => 'both',
                null !== $start => 'start',
                null !== $end => 'end',
                default => 'none',
            },
            'start' => null === $start ? '' : $this->format->date($start),
            'end' => null === $end ? '' : $this->format->date($end),
        ];
    }

    private static function cut(string $text, int $length): string
    {
        return mb_rtrim(mb_substr($text, 0, $length));
    }
}
