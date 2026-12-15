<?php

declare(strict_types=1);

namespace App\Portal\Form;

use App\Venues\ValueObject\Package;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * One place for the form of the price page and of the POST. The action ends in `#anfrage` because the browser
 * keeps that fragment across the POST, so a re-render opens at the form and not at the top of the page.
 *
 * The fresh form opens with Standard chosen (owner, 2026-12-15). That is the form's starting value, not the data
 * class's: a POST without a package still clears it and fails `NotBlank`.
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
        $data = new PackageRequestData();
        $data->package = Package::Standard;

        return $this->forms->create(PackageRequestType::class, $data, [
            'action' => $this->urls->generate('portal_offer_request').'#anfrage',
        ]);
    }
}
