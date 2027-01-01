<?php

declare(strict_types=1);

namespace App\Crm;

use App\Crm\Form\DealOfferData;
use App\Crm\Form\DealOfferType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final readonly class DealOfferForm
{
    public function __construct(
        private FormFactoryInterface $forms,
        private UrlGeneratorInterface $urls,
    ) {
    }

    /**
     * @return FormInterface<mixed>
     */
    public function form(string $dealId): FormInterface
    {
        $data = new DealOfferData();
        $data->contact = '019a0000-0000-7000-8000-000000000001';
        $data->subject = 'Angebot';
        $data->body = 'Text';

        return $this->forms->createNamed(DealOfferType::NAME, DealOfferType::class, $data, [
            'action' => $this->urls->generate('admin_crm_deals_offer', ['id' => $dealId]),
            'contacts' => ['019a0000-0000-7000-8000-000000000001' => 'Laura'],
            'filled_at_sending' => ['{offer.link}'],
        ]);
    }
}
