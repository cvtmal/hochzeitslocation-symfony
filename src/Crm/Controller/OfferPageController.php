<?php

declare(strict_types=1);

namespace App\Crm\Controller;

use App\Crm\ReadModel\PublicOfferQuery;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The personal link of an offer mail (S38), without a login. Every dead link gets the same page with a 404, rendered here
 * and not thrown, so that the token stays out of the log. `OfferPageHeadersListener` sets the headers.
 */
final class OfferPageController extends AbstractController
{
    public function __construct(
        private readonly PublicOfferQuery $offers,
        private readonly ClockInterface $clock,
    ) {
    }

    #[Route(path: ['de' => '/angebot/{token}'], name: 'crm_offer', methods: ['GET'])]
    public function __invoke(string $token): Response
    {
        $offer = $this->offers->byToken($token, $this->clock->now());

        return null === $offer ? $this->unavailable() : $this->render('crm/offer/show.html.twig', ['offer' => $offer]);
    }

    /**
     * Every other address below a link, with any method. Without it the router throws, and its message in the log
     * holds the token. Without `utf8: false` the pattern would not match an address that is not UTF-8 (`%FF`).
     */
    #[Route(path: ['de' => '/angebot/{token}/{rest}'], name: 'crm_offer_fallback', requirements: ['rest' => '.*'], defaults: ['rest' => ''], priority: -1, utf8: false)]
    public function fallback(string $token): Response
    {
        return null === $this->offers->byToken($token, $this->clock->now())
            ? $this->unavailable()
            : $this->redirectToRoute('crm_offer', ['token' => $token], Response::HTTP_SEE_OTHER);
    }

    private function unavailable(): Response
    {
        return $this->render('crm/offer/unavailable.html.twig', response: new Response(status: Response::HTTP_NOT_FOUND));
    }
}
