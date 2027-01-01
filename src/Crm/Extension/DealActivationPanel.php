<?php

declare(strict_types=1);

namespace App\Crm\Extension;

use App\Admin\Extension\RecordPanel;
use App\Crm\DealActivationForm;
use App\Crm\Form\ContractTermType;
use App\Crm\Form\DealActivationType;
use App\Crm\ReadModel\DealActivationQuery;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * «Aktivierung» on a deal's page (S39): the package to activate, or the term and its correction. Each state has one
 * dialog at most, so the panel builds one form. A refused form comes back through the request attribute that
 * `DealActivationController` sets, as the offer's does.
 */
final readonly class DealActivationPanel implements RecordPanel
{
    public const string FORM_ATTRIBUTE = '_deal_activation_form';

    public function __construct(
        private DealActivationQuery $activations,
        private DealActivationForm $forms,
        private RequestStack $requests,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function recordType(): string
    {
        return 'deal';
    }

    public function template(): string
    {
        return 'admin/crm/deal/_activation_panel.html.twig';
    }

    public function context(string $recordId): array
    {
        $deal = $this->activations->ofDeal($recordId) ?? throw new \LogicException('The page shows an existing deal.');

        return [
            'activation' => $deal,
            'activate_form' => $deal->waiting
                ? $this->forms->view($this->refused(DealActivationType::NAME) ?? $this->forms->activation($deal, $this->urls->generate('admin_crm_deals_activate', ['id' => $recordId])))
                : null,
            'term_form' => !$deal->waiting && ($deal->won || $deal->hasTerm())
                ? ($this->refused(ContractTermType::NAME) ?? $this->forms->term($deal, $this->urls->generate('admin_crm_deals_term', ['id' => $recordId])))->createView()
                : null,
        ];
    }

    public function priority(): int
    {
        return 150;
    }

    public function requiredRole(): string
    {
        return 'ROLE_EDITOR';
    }

    /**
     * @return FormInterface<mixed>|null
     */
    private function refused(string $name): ?FormInterface
    {
        $form = $this->requests->getCurrentRequest()?->attributes->get(self::FORM_ATTRIBUTE);

        return $form instanceof FormInterface && $form->getName() === $name ? $form : null;
    }
}
