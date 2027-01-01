<?php

declare(strict_types=1);

namespace App\Crm;

use App\Crm\Command\SendRenewalNotice;
use App\Crm\Exception\ContactNotFound;
use App\Crm\Exception\ContactOfAnotherCompany;
use App\Crm\Exception\DealNotFound;
use App\Crm\Exception\DealNotRenewable;
use App\Crm\Exception\NoEmailAddress;
use App\Crm\Exception\NoTaskAssignee;
use App\Crm\Exception\StaleProperty;
use App\Crm\Form\RenewalNoticeData;
use App\Crm\Form\RenewalNoticeType;
use App\Crm\ReadModel\CompanyRecordContact;
use App\Crm\ReadModel\RenewalNoticeDraft;
use App\Crm\ValueObject\ContractPeriod;
use App\Crm\ValueObject\EmailStatus;
use App\Crm\ValueObject\MergeFields;
use App\Crm\ValueObject\RenewalWindow;
use App\Crm\ValueObject\TaskDueDate;
use App\Shared\Twig\SwissFormatExtension;
use App\Shared\Uid\EntityId;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The form of the dialog «Hinweis senden», filled from the template `renewal_notice` (S41). The price stays a placeholder,
 * because the field beside the text can still change it; the first name as in `DealOfferForm`.
 */
final readonly class RenewalNoticeForm
{
    public function __construct(
        private FormFactoryInterface $forms,
        private MessageBusInterface $commandBus,
        private TranslatorInterface $translator,
        private SwissFormatExtension $format,
    ) {
    }

    /**
     * @return FormInterface<mixed>
     */
    public function form(RenewalNoticeDraft $draft, string $action): FormInterface
    {
        $only = 1 === \count($draft->contacts) ? $draft->contacts[0] : null;
        $next = ContractPeriod::next($draft->contractStartOn, $draft->contractEndOn);
        $fields = new MergeFields(null === $only ? MergeFields::FIRST_NAME : $only->firstName, $draft->locationName, $draft->venueName, [
            '{contract.end}' => $this->format->date($draft->contractEndOn),
            '{contract.cancel_until}' => $this->format->date(RenewalWindow::cancelUntil($draft->contractEndOn)),
            '{contract.next_term}' => $this->translator->trans('renewal.next_term', [
                'months' => ContractPeriod::lengthInMonths($draft->contractStartOn, $draft->contractEndOn),
                'start' => $this->format->date($next->start),
                'end' => $this->format->date($next->end),
            ], 'crm'),
            MergeFields::CONTRACT_PRICE => MergeFields::CONTRACT_PRICE,
        ]);
        $data = new RenewalNoticeData();
        $data->contact = $only?->id;
        $data->price = $draft->amountRappen;
        $data->subject = $fields->apply($draft->subject);
        $data->body = $fields->apply($draft->body);
        $data->expectedEnd = $draft->contractEndOn->format('Y-m-d');

        return $this->forms->createNamed(RenewalNoticeType::NAME, RenewalNoticeType::class, $data, [
            'action' => $action,
            'contacts' => array_column(array_map(
                static fn (CompanyRecordContact $contact): array => [$contact->id, \sprintf('%s (%s)', $contact->fullName(), $contact->email)],
                $draft->contacts,
            ), 1, 0),
            'filled_at_sending' => null === $only ? [MergeFields::FIRST_NAME, MergeFields::CONTRACT_PRICE] : [MergeFields::CONTRACT_PRICE],
        ]);
    }

    /**
     * A flash's type and key, or null: the page then shows the form again with its errors (S36).
     *
     * @param FormInterface<mixed> $form
     *
     * @return ?array{string, string}
     */
    public function send(FormInterface $form, Request $request, string $dealId, string $userId): ?array
    {
        $form->handleRequest($request);
        $data = $form->getData();
        \assert($data instanceof RenewalNoticeData);
        $expectedEnd = TaskDueDate::parse($data->expectedEnd);
        if (!$form->isSubmitted() || null === $expectedEnd) {
            return ['error', 'flash.action_failed'];
        }
        if (!$form->isValid() || null === $data->price) {
            return null;
        }

        try {
            $status = $this->commandBus->dispatch(new SendRenewalNotice(
                EntityId::generate(),
                $dealId,
                (string) $data->contact,
                (string) $data->subject,
                (string) $data->body,
                $data->price,
                $expectedEnd,
                $userId,
            ))->last(HandledStamp::class)?->getResult();
        } catch (HandlerFailedException $failure) {
            return ['error', match (true) {
                [] !== $failure->getWrappedExceptions(StaleProperty::class) => 'renewal.flash.stale',
                [] !== $failure->getWrappedExceptions(DealNotRenewable::class),
                [] !== $failure->getWrappedExceptions(DealNotFound::class) => 'renewal.flash.gone',
                [] !== $failure->getWrappedExceptions(ContactOfAnotherCompany::class),
                [] !== $failure->getWrappedExceptions(ContactNotFound::class),
                [] !== $failure->getWrappedExceptions(NoEmailAddress::class) => 'renewal.flash.contact_gone',
                [] !== $failure->getWrappedExceptions(NoTaskAssignee::class) => 'renewal.flash.no_admin',
                default => throw $failure,
            }];
        }
        if (EmailStatus::Sent !== $status) {
            $form->addError(new FormError($this->translator->trans('offer.error.not_sent', [], 'crm')));

            return null;
        }

        return ['success', 'renewal.flash.sent'];
    }
}
