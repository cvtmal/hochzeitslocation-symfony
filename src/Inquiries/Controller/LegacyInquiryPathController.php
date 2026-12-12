<?php

declare(strict_types=1);

namespace App\Inquiries\Controller;

use App\Venues\Controller\VenueDetailController;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The inquiry form posted to `/hochzeitslocation/{slug}/anfrage` until #64 moved it to
 * `/location/{slug}/anfrage`. A detail page opened before the deploy, or kept in a cache, still posts
 * to the old path.
 *
 * It answers 308, not 301 (D3): a browser turns a 301 into a GET and the couple's inquiry is lost,
 * while a 308 is one permanent hop that keeps the method and the body. No slug lookup and no rate
 * limiter: `inquiry_submit` accepts a history slug by itself and counts the request it then gets.
 * The answer is `no-store`, as every other answer to an inquiry POST.
 */
final class LegacyInquiryPathController extends AbstractController
{
    #[Route(path: ['de' => '/hochzeitslocation/{slug}/anfrage'], name: 'legacy_inquiry_submit', requirements: ['slug' => VenueDetailController::SLUG_REQUIREMENT], methods: ['POST'])]
    public function __invoke(string $slug): RedirectResponse
    {
        $response = $this->redirectToRoute('inquiry_submit', ['slug' => $slug], Response::HTTP_PERMANENTLY_REDIRECT);
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }
}
