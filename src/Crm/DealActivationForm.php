<?php

declare(strict_types=1);

namespace App\Crm;

use App\Crm\Command\ActivateDealPackage;
use App\Crm\Command\ChangeContractTerm;
use App\Crm\Exception\ContractEndsBeforeStart;
use App\Crm\Exception\DealNotFound;
use App\Crm\Exception\DealNotWaiting;
use App\Crm\Exception\StaleProperty;
use App\Crm\Form\ContractTermData;
use App\Crm\Form\ContractTermType;
use App\Crm\Form\DealActivationData;
use App\Crm\Form\DealActivationType;
use App\Crm\ReadModel\DealActivation;
use App\Crm\ValueObject\ContractPeriod;
use App\Crm\ValueObject\TaskDueDate;
use App\Venues\ValueObject\Package;
use Psr\Clock\ClockInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The forms «Paket aktivieren» and «Laufzeit ändern» (S39), for the deal's page and for the list of the deals that wait.
 * A handled form answers a flash's type and key, or null: the page then shows the form again with its errors (S36).
 */
final readonly class DealActivationForm
{
    private const array FAILED = ['error', 'flash.action_failed'];

    public function __construct(
        private FormFactoryInterface $forms,
        private MessageBusInterface $commandBus,
        private TranslatorInterface $translator,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @return FormInterface<mixed>
     */
    public function activation(DealActivation $deal, string $action): FormInterface
    {
        $data = new DealActivationData();
        $data->startOn = TaskDueDate::today($this->clock->now());
        $data->expected = $deal->current?->value;

        return $this->forms->createNamed(DealActivationType::NAME, DealActivationType::class, $data, ['action' => $action]);
    }

    /**
     * @return FormInterface<mixed>
     */
    public function term(DealActivation $deal, string $action): FormInterface
    {
        $data = new ContractTermData();
        $data->startOn = $data->expectedStartOn = $deal->startOn;
        $data->endOn = $data->expectedEndOn = $deal->endOn;

        return $this->forms->createNamed(ContractTermType::NAME, ContractTermType::class, $data, ['action' => $action]);
    }

    /**
     * @param FormInterface<mixed> $form
     *
     * @return ?array{string, string}
     */
    public function activate(FormInterface $form, Request $request, string $dealId): ?array
    {
        $form->handleRequest($request);
        $data = $form->getData();
        \assert($data instanceof DealActivationData);
        $expected = Package::tryFrom((string) $data->expected);
        if (!$form->isSubmitted() || null === $expected) {
            return self::FAILED;
        }
        $startOn = TaskDueDate::parse($data->startOn);
        if (!$form->isValid() || null === $startOn || null === $data->months) {
            return null;
        }

        try {
            $this->commandBus->dispatch(new ActivateDealPackage($dealId, $startOn, $data->months, $expected));
        } catch (HandlerFailedException $failure) {
            return ['error', match (true) {
                [] !== $failure->getWrappedExceptions(StaleProperty::class) => 'deal.activation.flash.stale',
                [] !== $failure->getWrappedExceptions(DealNotWaiting::class),
                [] !== $failure->getWrappedExceptions(DealNotFound::class) => 'deal.activation.flash.gone',
                default => throw $failure,
            }];
        }

        return ['success', 'deal.activation.flash.activated'];
    }

    /**
     * @param FormInterface<mixed> $form
     *
     * @return ?array{string, string}
     */
    public function changeTerm(FormInterface $form, Request $request, string $dealId): ?array
    {
        $form->handleRequest($request);
        if (!$form->isSubmitted()) {
            return self::FAILED;
        }
        if (!$form->isValid()) {
            return null;
        }

        $data = $form->getData();
        \assert($data instanceof ContractTermData);
        $command = new ChangeContractTerm(
            $dealId,
            TaskDueDate::parse($data->startOn),
            TaskDueDate::parse($data->endOn),
            TaskDueDate::parse($data->expectedStartOn),
            TaskDueDate::parse($data->expectedEndOn),
        );
        // Saved without a change: no command, so no row in the audit log.
        if ($command->startOn == $command->expectedStartOn && $command->endOn == $command->expectedEndOn) {
            return ['success', 'deal.activation.flash.term_saved'];
        }

        try {
            $this->commandBus->dispatch($command);
        } catch (HandlerFailedException $failure) {
            if ([] !== $failure->getWrappedExceptions(ContractEndsBeforeStart::class)) {
                $form->get('endOn')->addError(new FormError($this->translator->trans('deal.activation.term.ends_before_start', [], 'crm')));

                return null;
            }

            return ['error', match (true) {
                [] !== $failure->getWrappedExceptions(StaleProperty::class) => 'deal.activation.flash.term_stale',
                [] !== $failure->getWrappedExceptions(DealNotFound::class) => 'deal.activation.flash.gone',
                default => throw $failure,
            }];
        }

        return ['success', 'deal.activation.flash.term_saved'];
    }

    /**
     * «Paket aktivieren» with `term_end`, the end of what the fields hold now, or null while they give none.
     *
     * @param FormInterface<mixed> $form
     */
    public function view(FormInterface $form): FormView
    {
        $startOn = TaskDueDate::parse($form->get('startOn')->getData());
        $months = $form->get('months')->getData();
        $usable = null !== $startOn && \is_int($months) && $months >= ContractPeriod::MIN_MONTHS && $months <= ContractPeriod::MAX_MONTHS;

        $view = $form->createView();
        $view->vars['term_end'] = $usable ? ContractPeriod::ofMonths($startOn, $months)->end->format('d.m.Y') : null;

        return $view;
    }
}
