<?php

declare(strict_types=1);

namespace App\Billing\Controller;

use App\Billing\Exception\BillingNotConfigured;
use App\Billing\Exception\BillingRequestRefused;
use App\Billing\Exception\BillingUnavailable;
use App\Billing\Form\BillingSettingsData;
use App\Billing\Form\BillingSettingsType;
use App\Billing\Port\BillingSystem;
use App\Billing\ReadModel\BillingSettingsQuery;
use App\Billing\ReadModel\BillingSettingsRow;
use App\Shared\Translation\LocalizedRoutes;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * The settings of the billing system (S34): admins only, the token in full. `requiredRole()` of the sidebar item only
 * hides the link; this class is the gate.
 */
#[IsGranted('ROLE_ADMIN')]
#[Route('/admin/bexio', options: [LocalizedRoutes::UNLOCALIZED => true])]
final class BillingSettingsController extends AbstractController
{
    private const string TEMPLATE = 'admin/billing/settings/edit.html.twig';

    public function __construct(
        private readonly BillingSettingsQuery $settings,
        private readonly BillingSystem $billing,
        private readonly MessageBusInterface $commandBus,
    ) {
    }

    #[Route('', name: 'admin_billing_settings', methods: ['GET', 'POST'])]
    public function edit(Request $request): Response
    {
        $stored = $this->settings->current();
        $data = BillingSettingsData::fromRow($stored);
        $form = $this->createForm(BillingSettingsType::class, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $changed = $data->changedFields($stored);
            // An unchanged save dispatches nothing, so it leaves no audit row.
            if ([] !== $changed) {
                $this->commandBus->dispatch($data->toCommand($changed));
            }
            $this->addFlash('success', new TranslatableMessage('settings.flash.saved', [], 'billing'));

            return $this->redirectToRoute('admin_billing_settings', status: Response::HTTP_SEE_OTHER);
        }

        return $this->page($form, $stored, null);
    }

    /**
     * Checks what is stored, and offers the ids of the billing system in the form. It changes nothing, so it is a GET.
     */
    #[Route('/pruefen', name: 'admin_billing_settings_check', methods: ['GET'])]
    public function check(): Response
    {
        $choices = [];

        try {
            $check = $this->billing->check();
            $open = [];
            foreach ($check->settings as $setting) {
                $choices[$setting->name] = $setting->choices;
                if (!$setting->isChosen()) {
                    $open[] = $setting->name;
                }
            }
            $result = ['company' => $check->account, 'user' => $check->user, 'open' => $open];
        } catch (BillingNotConfigured $exception) {
            $result = ['error' => $exception->translationKey];
        } catch (BillingUnavailable $exception) {
            $result = ['error' => 'settings.check.unavailable', 'detail' => $exception->getMessage()];
        } catch (BillingRequestRefused $exception) {
            $result = ['error' => 'settings.check.refused', 'detail' => $exception->getMessage()];
        }

        $stored = $this->settings->current();
        $form = $this->createForm(BillingSettingsType::class, BillingSettingsData::fromRow($stored), [
            'action' => $this->generateUrl('admin_billing_settings'),
            'choices' => $choices,
        ]);

        return $this->page($form, $stored, $result);
    }

    /**
     * @param FormInterface<mixed>      $form
     * @param array<string, mixed>|null $result
     */
    private function page(FormInterface $form, BillingSettingsRow $stored, ?array $result): Response
    {
        return $this->render(self::TEMPLATE, [
            'form' => $form,
            'token_stored_at' => $stored->apiTokenStoredAt,
            'connected_at' => $stored->connectedAt,
            'can_connect' => $stored->canConnect(),
            'return_url' => $this->generateUrl('billing_connection_return', referenceType: UrlGeneratorInterface::ABSOLUTE_URL),
            'result' => $result,
        ]);
    }
}
