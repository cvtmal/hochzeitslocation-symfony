<?php

declare(strict_types=1);

namespace App\Crm\Extension;

use App\Admin\Extension\RecordPanel;
use App\Crm\DealOfferForm;
use App\Crm\OfferConfirmationFields;
use App\Crm\ReadModel\DealOfferDraftQuery;
use App\Crm\ReadModel\DealOfferQuery;
use Psr\Clock\ClockInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The offers on a deal's page and the dialog «Angebot senden» (S38). A refused form comes back through the request
 * attribute that `DealOfferController` sets on its GET sub-request of the page, never a forward (D1).
 */
final readonly class DealOfferPanel implements RecordPanel
{
    public const string FORM_ATTRIBUTE = '_deal_offer_form';

    public function __construct(
        private DealOfferDraftQuery $drafts,
        private DealOfferQuery $offers,
        private DealOfferForm $form,
        private OfferConfirmationFields $fields,
        private RequestStack $requests,
        private ClockInterface $clock,
    ) {
    }

    public function recordType(): string
    {
        return 'deal';
    }

    public function template(): string
    {
        return 'admin/crm/deal/_offer_panel.html.twig';
    }

    public function context(string $recordId): array
    {
        $draft = $this->drafts->forDeal($recordId) ?? throw new \LogicException('The page shows an existing deal.');
        $refused = $this->requests->getCurrentRequest()?->attributes->get(self::FORM_ATTRIBUTE);
        $form = $refused instanceof FormInterface ? $refused : ($draft->isSendable() ? $this->form->form($draft) : null);

        return [
            'offers' => $this->offers->ofDeal($recordId, $this->clock->now()),
            'offer_fields' => $this->fields->all(),
            'offer_lost' => $draft->lost,
            'offer_gaps' => $draft->gaps(),
            'offer_form' => $form?->createView(),
        ];
    }

    public function priority(): int
    {
        return 200;
    }

    public function requiredRole(): string
    {
        return 'ROLE_EDITOR';
    }
}
