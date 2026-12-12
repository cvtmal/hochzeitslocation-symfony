<?php

declare(strict_types=1);

namespace App\Portal\Form;

use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * One place for the form of the price page and of the POST. The action ends in `#anfrage` because the browser
 * keeps that fragment across the POST, so a re-render opens at the form and not at the top of the page.
 */
final readonly class PackageRequestFormFactory
{
    public function __construct(
        private FormFactoryInterface $forms,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function create(): FormInterface
    {
        return $this->forms->create(PackageRequestType::class, new PackageRequestData(), [
            'action' => $this->urls->generate('portal_offer_request').'#anfrage',
        ]);
    }
}
