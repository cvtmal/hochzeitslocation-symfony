<?php

declare(strict_types=1);

namespace App\Billing\Controller;

use App\Billing\BillingFailure;
use App\Billing\Exception\InvoiceNotFound;
use App\Billing\Exception\InvoiceNotInState;
use App\Billing\Exception\StaleInvoice;
use App\Billing\Extension\CustomerDirectory;
use App\Billing\Form\InvoiceData;
use App\Billing\Form\InvoiceType;
use App\Billing\Form\PickCompanyType;
use App\Billing\ReadModel\InvoiceListQuery;
use App\Billing\ReadModel\InvoiceListRow;
use App\Billing\ReadModel\InvoiceRecordQuery;
use App\Billing\ValueObject\BillingFlash;
use App\Billing\ValueObject\InvoiceStatus;
use App\Shared\Translation\LocalizedRoutes;
use App\Shared\Uid\EntityId;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Writes an invoice while it is a draft (S35). A new one starts from a Location or a deal in the address, which the
 * POST reads again, so neither is ever a field. A refused form re-renders with 422 through `render()`.
 */
#[IsGranted('ROLE_ADMIN')]
#[Route('/admin/rechnungen', options: [LocalizedRoutes::UNLOCALIZED => true])]
final class InvoiceEditController extends AbstractController
{
    public function __construct(
        private readonly CustomerDirectory $customers,
        private readonly InvoiceRecordQuery $records,
        private readonly InvoiceListQuery $invoices,
        private readonly MessageBusInterface $commandBus,
        private readonly FormFactoryInterface $forms,
        private readonly TranslatorInterface $translator,
        private readonly ClockInterface $clock,
    ) {
    }

    #[Route('/neu', name: 'admin_billing_invoices_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $query = $request->query->all();
        $source = '' === ($query['deal'] ?? '') ? 'company' : 'deal';
        $sourceId = $query[$source] ?? '';
        if ('' === $sourceId) {
            return $this->pickCompany($request->query->has('company'));
        }

        $prefill = match (true) {
            !\is_string($sourceId) => null,
            'deal' === $source => $this->customers->forDeal($sourceId),
            default => $this->customers->forCompany($sourceId),
        } ?? throw $this->createNotFoundException();

        $data = InvoiceData::fromPrefill($prefill, $this->clock->now(), self::postedRows($request));
        $form = $this->createForm(InvoiceType::class, $data, [
            'action' => $this->generateUrl('admin_billing_invoices_new', [$source => $sourceId]),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $id = EntityId::generate();
            $this->commandBus->dispatch($data->toCreate($id, $prefill));

            return $this->saved($id);
        }

        return $this->render('admin/billing/invoice/new.html.twig', [
            'form' => $form,
            'existing' => null === $prefill->dealId ? [] : $this->notCancelled($prefill->dealId),
        ]);
    }

    #[Route('/{id}/bearbeiten', name: 'admin_billing_invoices_edit', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'])]
    public function edit(string $id, Request $request): Response
    {
        $invoice = $this->records->find($id) ?? throw $this->createNotFoundException();
        if (!$invoice->status->isEditable()) {
            return $this->noDraft($id);
        }

        $data = InvoiceData::fromRecord($invoice, self::postedRows($request));
        $form = $this->createForm(InvoiceType::class, $data, [
            'stored' => true,
            'action' => $this->generateUrl('admin_billing_invoices_edit', ['id' => $id]),
        ]);
        $form->handleRequest($request);

        $stale = false;
        if ($form->isSubmitted() && $form->isValid()) {
            // An unchanged save dispatches nothing, so it leaves no audit row.
            if ($data->matches($invoice)) {
                return $this->saved($id);
            }

            try {
                $this->commandBus->dispatch($data->toChange($invoice));

                return $this->saved($id);
            } catch (HandlerFailedException $failure) {
                if ([] !== $failure->getWrappedExceptions(InvoiceNotFound::class)) {
                    throw $this->createNotFoundException();
                }
                if ([] !== $failure->getWrappedExceptions(InvoiceNotInState::class)) {
                    return $this->noDraft($id);
                }
                $message = BillingFailure::message($failure) ?? throw $failure;
                $form->addError(new FormError($message->trans($this->translator)));
                $stale = [] !== $failure->getWrappedExceptions(StaleInvoice::class);
            }
        }

        return $this->render(
            'admin/billing/invoice/edit.html.twig',
            ['form' => $form, 'invoice' => $invoice, 'stale' => $stale],
            new Response(status: $stale ? Response::HTTP_CONFLICT : Response::HTTP_OK),
        );
    }

    /**
     * @param bool $refused the form was sent without a choice
     */
    private function pickCompany(bool $refused): Response
    {
        $form = $this->forms->createNamed('', PickCompanyType::class, null, [
            'company_url' => $this->customers->lookupUrl(),
            'action' => $this->generateUrl('admin_billing_invoices_new'),
        ]);
        if ($refused) {
            $form->get('company')->addError(new FormError($this->translator->trans('billing.invoice.company', [], 'validators')));
        }

        return $this->render(
            'admin/billing/invoice/pick_company.html.twig',
            ['form' => $form],
            new Response(status: $refused ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK),
        );
    }

    /**
     * @return list<InvoiceListRow>
     */
    private function notCancelled(string $dealId): array
    {
        return array_values(array_filter(
            $this->invoices->ofDeal($dealId),
            static fn (InvoiceListRow $invoice): bool => InvoiceStatus::Cancelled !== $invoice->status,
        ));
    }

    private function saved(string $id): Response
    {
        $this->addFlash('success', BillingFlash::message('invoice.form.saved'));

        return $this->redirectToRoute('admin_billing_invoices_show', ['id' => $id], Response::HTTP_SEE_OTHER);
    }

    private function noDraft(string $id): Response
    {
        $this->addFlash('error', BillingFlash::message('invoice.edit.no_draft'));

        return $this->redirectToRoute('admin_billing_invoices_show', ['id' => $id], Response::HTTP_SEE_OTHER);
    }

    /**
     * How many rows of lines the request has, whatever else is wrong with it: 0 when there is no such list.
     */
    private static function postedRows(Request $request): int
    {
        $posted = $request->request->all()['invoice'] ?? null;
        $lines = \is_array($posted) ? $posted['lines'] ?? null : null;

        return \is_array($lines) ? \count($lines) : 0;
    }
}
