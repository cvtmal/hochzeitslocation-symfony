<?php

declare(strict_types=1);

namespace App\Billing\Controller;

use App\Shared\Translation\LocalizedRoutes;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Where the billing system sends the admin back to. The browser comes from another site, so it does not send the
 * `SameSite=Strict` session cookie, and the back office would answer with the login. This page is outside of it, knows
 * nothing and does nothing but open the next address itself: that request comes from our own page and has the cookie.
 *
 * The address is registered over there. A change here needs a change there.
 */
final class BillingConnectionReturnController extends AbstractController
{
    private const array PASSED_ON = ['code', 'state', 'error'];

    #[Route('/bexio/verbunden', name: 'billing_connection_return', methods: ['GET'], options: [LocalizedRoutes::UNLOCALIZED => true])]
    public function __invoke(Request $request): Response
    {
        $query = array_filter(
            array_intersect_key($request->query->all(), array_flip(self::PASSED_ON)),
            static fn (mixed $value): bool => \is_string($value) && mb_check_encoding($value, 'UTF-8'),
        );

        $response = $this->render('billing/connection_return.html.twig', [
            'next' => $this->generateUrl('admin_billing_connection_finish', $query),
        ]);
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
