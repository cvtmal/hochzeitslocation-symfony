<?php

declare(strict_types=1);

namespace App\Crm;

use App\Crm\Form\DealOfferData;
use App\Crm\Form\DealOfferType;
use App\Crm\ReadModel\CompanyRecordContact;
use App\Crm\ReadModel\DealOfferDraft;
use App\Crm\ValueObject\MergeFields;
use App\Shared\ValueObject\Chf;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The form of the dialog «Angebot senden», filled from the template `offer` (S38). The link stays a placeholder, because
 * its token exists only once the mail goes. So does the first name when there are several contacts: a greeting filled for
 * one of them could name the wrong person (D4).
 */
final readonly class DealOfferForm
{
    public function __construct(
        private FormFactoryInterface $forms,
        private UrlGeneratorInterface $urls,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @param DealOfferDraft $draft a sendable one
     *
     * @return FormInterface<mixed>
     */
    public function form(DealOfferDraft $draft): FormInterface
    {
        if (null === $draft->package || null === $draft->amountRappen || [] === $draft->contacts) {
            throw new \LogicException('An offer with gaps has no form.');
        }
        $only = 1 === \count($draft->contacts) ? $draft->contacts[0] : null;
        $fields = new MergeFields(null === $only ? MergeFields::FIRST_NAME : $only->firstName, $draft->locationName, $draft->venueName, [
            '{offer.package}' => $draft->package->trans($this->translator),
            '{offer.price}' => Chf::display($draft->amountRappen),
            '{offer.term}' => $this->translator->trans('offer.term', [], 'crm'),
            MergeFields::OFFER_LINK => MergeFields::OFFER_LINK,
        ]);

        $data = new DealOfferData();
        $data->contact = $only?->id;
        $data->subject = $fields->apply($draft->subject);
        $data->body = $fields->apply($draft->body);
        $data->expectedPackage = $draft->package->value;
        $data->expectedAmount = (string) $draft->amountRappen;

        return $this->forms->createNamed(DealOfferType::NAME, DealOfferType::class, $data, [
            'action' => $this->urls->generate('admin_crm_deals_offer', ['id' => $draft->dealId]),
            'contacts' => array_column(array_map(
                static fn (CompanyRecordContact $contact): array => [$contact->id, \sprintf('%s (%s)', $contact->fullName(), $contact->email)],
                $draft->contacts,
            ), 1, 0),
            'filled_at_sending' => null === $only ? [MergeFields::FIRST_NAME, MergeFields::OFFER_LINK] : [MergeFields::OFFER_LINK],
        ]);
    }
}
