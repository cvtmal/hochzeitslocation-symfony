<?php

declare(strict_types=1);

namespace App\Billing\Controller;

use App\Billing\BillingFailure;
use App\Billing\Command\ConnectBilling;
use App\Billing\Command\DisconnectBilling;
use App\Billing\Exception\BillingNotConfigured;
use App\Billing\Exception\BillingRequestRefused;
use App\Billing\Exception\BillingUnavailable;
use App\Billing\Port\BillingAuthorization;
use App\Billing\ValueObject\BillingFlash;
use App\Shared\Translation\LocalizedRoutes;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * Connects the site to the billing system and ends the connection: admins only, like the settings. Between start() and
 * finish() the person agrees over there and comes back through {@see BillingConnectionReturnController}.
 */
#[IsGranted('ROLE_ADMIN')]
#[Route('/admin/bexio', options: [LocalizedRoutes::UNLOCALIZED => true])]
final class BillingConnectionController extends AbstractController
{
    public const string TOKEN = 'submit';

    private const string SESSION_KEY = 'billing_connection';
    private const int SECONDS_TO_AGREE = 600;

    public function __construct(
        private readonly BillingAuthorization $authorization,
        private readonly MessageBusInterface $commandBus,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * A GET, because `form-action 'self'` blocks a form whose answer leads to another site. It changes only the
     * session, and the strict session cookie keeps other sites from starting it.
     */
    #[Route('/verbinden', name: 'admin_billing_connection_start', methods: ['GET'])]
    public function start(SessionInterface $session): Response
    {
        $state = bin2hex(random_bytes(32));
        $verifier = bin2hex(random_bytes(32));

        try {
            $url = $this->authorization->url($this->returnUrl(), $state, $verifier);
        } catch (BillingNotConfigured) {
            return $this->back('error', BillingFlash::message('settings.connection.flash.client_missing'));
        }

        $session->set(self::SESSION_KEY, ['state' => $state, 'verifier' => $verifier, 'started' => $this->clock->now()->getTimestamp()]);

        return $this->redirect($url, Response::HTTP_SEE_OTHER);
    }

    /**
     * A GET that writes: only the browser that started it knows the state, and each state works once.
     */
    #[Route('/verbinden/abschluss', name: 'admin_billing_connection_finish', methods: ['GET'])]
    public function finish(Request $request, SessionInterface $session): Response
    {
        $started = $session->remove(self::SESSION_KEY);
        $query = $request->query->all();
        $state = $query['state'] ?? null;
        $code = $query['code'] ?? null;

        if (!\is_array($started)
            || !\is_string($state)
            || !hash_equals($started['state'], $state)
            || $this->clock->now()->getTimestamp() - $started['started'] > self::SECONDS_TO_AGREE
        ) {
            return $this->back('error', BillingFlash::message('settings.connection.flash.expired'));
        }

        if (!\is_string($code) || '' === $code) {
            return $this->back('error', BillingFlash::message('settings.connection.flash.denied'));
        }

        try {
            $tokens = $this->authorization->exchange($code, $this->returnUrl(), $started['verifier']);
            $this->commandBus->dispatch(new ConnectBilling($tokens));
        } catch (BillingNotConfigured|BillingRequestRefused|BillingUnavailable|HandlerFailedException $failure) {
            return $this->back('error', BillingFailure::message($failure) ?? throw $failure);
        }

        return $this->back('success', BillingFlash::message('settings.connection.flash.connected'));
    }

    #[Route('/trennen', name: 'admin_billing_connection_end', methods: ['POST'])]
    public function end(Request $request): Response
    {
        $token = $request->request->all()['_token'] ?? null;
        if (!\is_string($token) || !$this->isCsrfTokenValid(self::TOKEN, $token)) {
            return $this->back('error', BillingFlash::message('settings.connection.flash.not_ended'));
        }

        $this->commandBus->dispatch(new DisconnectBilling());

        return $this->back('success', BillingFlash::message('settings.connection.flash.ended'));
    }

    private function returnUrl(): string
    {
        return $this->generateUrl('billing_connection_return', referenceType: UrlGeneratorInterface::ABSOLUTE_URL);
    }

    private function back(string $type, TranslatableMessage $message): Response
    {
        $this->addFlash($type, $message);

        return $this->redirectToRoute('admin_billing_settings', status: Response::HTTP_SEE_OTHER);
    }
}
