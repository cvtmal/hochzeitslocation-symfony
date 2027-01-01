<?php

declare(strict_types=1);

namespace App\Crm\Extension;

use App\Admin\Extension\RecordPanel;
use App\Crm\DealOfferForm;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The offers on a deal's page and the dialog «Angebot senden» (S38). A refused form comes back through the request
 * attribute that `DealOfferController` sets on its forward to the page (D1).
 */
final readonly class DealOfferPanel implements RecordPanel
{
    public const string FORM_ATTRIBUTE = '_deal_offer_form';

    public function __construct(
        private DealOfferForm $form,
        private RequestStack $requests,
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
        $refused = $this->requests->getCurrentRequest()?->attributes->get(self::FORM_ATTRIBUTE);
        $form = $refused instanceof FormInterface ? $refused : $this->form->form($recordId);

        return ['offer_form' => $form->createView()];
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
