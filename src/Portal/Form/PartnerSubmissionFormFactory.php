<?php

declare(strict_types=1);

namespace App\Portal\Form;

use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * One place for the partner form of /backlink and of its POST (#84), as `PackageRequestFormFactory` is for the price
 * page. The action ends in `#eintragen`, the form's section, because the browser keeps that fragment across the POST,
 * so a re-render opens at the form and not at the top of the page.
 */
final readonly class PartnerSubmissionFormFactory
{
    public const string SECTION = 'eintragen';

    public function __construct(
        private FormFactoryInterface $forms,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function create(): FormInterface
    {
        return $this->forms->create(PartnerSubmissionType::class, new PartnerSubmissionData(), [
            'action' => $this->urls->generate('portal_backlink_submit').'#'.self::SECTION,
        ]);
    }
}
