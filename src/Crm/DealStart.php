<?php

declare(strict_types=1);

namespace App\Crm;

use App\Crm\Exception\CompanyHasNoVenue;
use App\Crm\Exception\CompanyNotFound;
use App\Crm\Form\DealData;
use App\Crm\Form\DealType;
use App\Crm\ReadModel\CompanyRecordQuery;
use App\Shared\Uid\EntityId;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The form of the dialog "Deal starten": a Location's pages and «Deals» show it. The page that takes the POST renders
 * itself again with 422 when `handle()` gives no id, and the dialog reopens with the errors (S36).
 */
final readonly class DealStart
{
    public function __construct(
        private FormFactoryInterface $forms,
        private MessageBusInterface $commandBus,
        private CompanyRecordQuery $companies,
        private TranslatorInterface $translator,
        private UrlGeneratorInterface $urls,
    ) {
    }

    /**
     * @param string|null $companyId the fixed Location; without it the form asks for one
     *
     * @return FormInterface<mixed>
     */
    public function form(string $action, ?string $companyId = null): FormInterface
    {
        $data = new DealData();
        $data->company = $companyId;

        return $this->forms->createNamed(DealType::NAME, DealType::class, $data, [
            'action' => $action,
            'company_url' => null === $companyId ? $this->urls->generate('admin_api_crm_companies', ['eintrag' => 1]) : null,
        ]);
    }

    /**
     * @param FormInterface<mixed> $form
     *
     * @return string|null the new deal's id, or null when nothing was started
     */
    public function handle(FormInterface $form, Request $request, string $starterId): ?string
    {
        $form->handleRequest($request);
        if (!$form->isSubmitted() || !$form->isValid()) {
            return null;
        }

        $data = $form->getData();
        \assert($data instanceof DealData);
        $id = EntityId::generate();
        try {
            $this->commandBus->dispatch($data->toCommand($id, $starterId));
        } catch (HandlerFailedException $failure) {
            ($form->has('company') ? $form->get('company') : $form)->addError(new FormError($this->refusal($failure)));

            return null;
        }

        return $id;
    }

    /**
     * @param FormInterface<mixed> $form
     */
    public function view(FormInterface $form): FormView
    {
        $view = $form->createView();
        $data = $form->getData();
        \assert($data instanceof DealData);
        if (isset($view->children['company']) && null !== $data->company) {
            $view->children['company']->vars['display_value'] = $this->companies->name($data->company) ?? '';
        }

        return $view;
    }

    /**
     * @throws HandlerFailedException when the handler failed for another reason
     */
    private function refusal(HandlerFailedException $failure): string
    {
        foreach ($failure->getWrappedExceptions() as $exception) {
            return match (true) {
                $exception instanceof CompanyNotFound => $this->translator->trans('crm.deal.company', [], 'validators'),
                $exception instanceof CompanyHasNoVenue => $this->translator->trans('deal.start.needs_venue', [], 'crm'),
                default => throw $failure,
            };
        }

        throw $failure;
    }
}
