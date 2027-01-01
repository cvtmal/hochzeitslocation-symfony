<?php

declare(strict_types=1);

namespace App\Billing\Controller;

use App\Admin\Form\ConfirmActionType;
use App\Billing\BillingFailure;
use App\Billing\Command\RefreshInvoices;
use App\Billing\ReadModel\InvoiceListQuery;
use App\Billing\ValueObject\BillingFlash;
use App\Billing\ValueObject\InvoiceTab;
use App\Shared\Translation\LocalizedRoutes;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * The invoices, a tab per state (S35). `requiredRole()` of the sidebar item only hides the link; this class is the gate.
 */
#[IsGranted('ROLE_ADMIN')]
#[Route('/admin/rechnungen', options: [LocalizedRoutes::UNLOCALIZED => true])]
final class InvoiceListController extends AbstractController
{
    private const string REFRESH_FORM = 'refresh_invoices';

    public function __construct(
        private readonly InvoiceListQuery $invoices,
        private readonly FormFactoryInterface $forms,
        private readonly MessageBusInterface $commandBus,
    ) {
    }

    #[Route('', name: 'admin_billing_invoices', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $tab = InvoiceTab::tryFrom(self::query($request, 'status')) ?? InvoiceTab::All;
        $page = filter_var(self::query($request, 'page'), \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $counts = $this->invoices->counts();

        return $this->render('admin/billing/invoice/index.html.twig', [
            'tab' => $tab,
            'tabs' => InvoiceTab::cases(),
            'counts' => $counts,
            'list' => $this->invoices->page($tab, false === $page ? 1 : $page, $counts),
            'refresh_form' => $this->refreshForm()->createView(),
        ]);
    }

    #[Route('/abrufen', name: 'admin_billing_invoices_refresh_all', methods: ['POST'])]
    public function refreshAll(Request $request): Response
    {
        $form = $this->refreshForm();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                /** @var list<string> $unknown */
                $unknown = $this->commandBus->dispatch(new RefreshInvoices())->last(HandledStamp::class)?->getResult() ?? [];
                if ([] === $unknown) {
                    $this->addFlash('success', BillingFlash::message('invoice.flash.refreshed_all'));
                } else {
                    $this->addFlash('error', BillingFlash::message('invoice.flash.refreshed_except', ['numbers' => implode(', ', $unknown)]));
                }
            } catch (HandlerFailedException $failure) {
                $this->addFlash('error', BillingFailure::message($failure) ?? throw $failure);
            }
        } else {
            $this->addFlash('error', BillingFlash::message('invoice.flash.action_failed'));
        }

        return $this->redirectToRoute('admin_billing_invoices', status: Response::HTTP_SEE_OTHER);
    }

    /**
     * @return FormInterface<mixed>
     */
    private function refreshForm(): FormInterface
    {
        return $this->forms->createNamed(self::REFRESH_FORM, ConfirmActionType::class, null, [
            'action' => $this->generateUrl('admin_billing_invoices_refresh_all'),
        ]);
    }

    private static function query(Request $request, string $name): string
    {
        $value = $request->query->all()[$name] ?? null;

        return \is_string($value) ? $value : '';
    }
}
