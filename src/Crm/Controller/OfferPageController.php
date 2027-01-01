<?php

declare(strict_types=1);

namespace App\Crm\Controller;

use App\Crm\Command\ConfirmDealOffer;
use App\Crm\Exception\OfferNotValid;
use App\Crm\Form\OfferConfirmationType;
use App\Crm\Mailer\OfferConfirmationMailer;
use App\Crm\ReadModel\PublicOfferQuery;
use App\Crm\ValueObject\OfferConfirmationNotice;
use App\Shared\Security\ClientIpKey;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Symfony\Component\RateLimiter\RateLimit;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The personal link of an offer mail (S38), without a login: a GET shows the offer with the form, a POST confirms it and
 * redirects back, and a confirmed offer thanks the venue from then on. Every dead link gets the same page with a 404, rendered here
 * and not thrown, so that the token stays out of the log. `OfferPageHeadersListener` sets the headers. Both addresses take
 * from `offer_view` (rate_limiter.yaml) before they look a token up, so it slows guessing too; a valid confirmation takes
 * from `offer_confirm` as well.
 */
final class OfferPageController extends AbstractController
{
    public function __construct(
        private readonly PublicOfferQuery $offers,
        private readonly ClockInterface $clock,
        private readonly RateLimiterFactoryInterface $offerViewLimiter,
        private readonly RateLimiterFactoryInterface $offerConfirmLimiter,
        private readonly ClientIpKey $clientIpKey,
        private readonly MessageBusInterface $commandBus,
        private readonly OfferConfirmationMailer $mailer,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route(path: ['de' => '/angebot/{token}'], name: 'crm_offer', methods: ['GET', 'POST'])]
    public function __invoke(Request $request, string $token): Response
    {
        $this->limit($request);
        $offer = $this->offers->byToken($token, $this->clock->now());
        if (null === $offer) {
            return $this->unavailable();
        }
        if ($offer->confirmed) {
            return $request->isMethod('POST') ? $this->back($token) : $this->render('crm/offer/show.html.twig', ['offer' => $offer, 'form' => null]);
        }

        $form = $this->createForm(OfferConfirmationType::class, null, ['action' => $this->generateUrl('crm_offer', ['token' => $token])]);
        $form->handleRequest($request);
        if (!$form->isSubmitted() || !$form->isValid()) {
            // A POST without the form's fields is not submitted, and still no success.
            $status = $request->isMethod('POST') ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK;

            return $this->render('crm/offer/show.html.twig', ['offer' => $offer, 'form' => $form], new Response(status: $status));
        }

        $limit = $this->offerConfirmLimiter->create($this->clientIpKey->of($request))->consume();
        if (!$limit->isAccepted()) {
            $form->addError(new FormError($this->translator->trans('offer.public.confirm.too_many', [], 'crm')));

            return $this->render('crm/offer/show.html.twig', ['offer' => $offer, 'form' => $form], new Response(
                status: Response::HTTP_TOO_MANY_REQUESTS,
                headers: ['Retry-After' => (string) self::secondsToWait($limit)],
            ));
        }

        /** @var array<string, string|null> $data */
        $data = $form->getData();
        try {
            $notice = $this->commandBus->dispatch(new ConfirmDealOffer($offer->id, array_filter($data, static fn (?string $answer): bool => null !== $answer && '' !== $answer)))
                ->last(HandledStamp::class)?->getResult();
        } catch (HandlerFailedException $exception) {
            // Replaced, expired or lost since the lookup above.
            if ([] !== $exception->getWrappedExceptions(OfferNotValid::class)) {
                return $this->unavailable();
            }

            throw $exception;
        }
        if ($notice instanceof OfferConfirmationNotice) {
            $this->mailer->send($notice);
        }

        return $this->back($token);
    }

    /**
     * Every other address below a link, with any method. Without it the router throws, and its message in the log
     * holds the token. Without `utf8: false` the pattern would not match an address that is not UTF-8 (`%FF`).
     */
    #[Route(path: ['de' => '/angebot/{token}/{rest}'], name: 'crm_offer_fallback', requirements: ['rest' => '.*'], defaults: ['rest' => ''], priority: -1, utf8: false)]
    public function fallback(Request $request, string $token): Response
    {
        $this->limit($request);

        return null === $this->offers->byToken($token, $this->clock->now())
            ? $this->unavailable()
            : $this->back($token);
    }

    private function back(string $token): Response
    {
        return $this->redirectToRoute('crm_offer', ['token' => $token], Response::HTTP_SEE_OTHER);
    }

    private function limit(Request $request): void
    {
        $limit = $this->offerViewLimiter->create($this->clientIpKey->of($request))->consume();
        if (!$limit->isAccepted()) {
            throw new TooManyRequestsHttpException(self::secondsToWait($limit));
        }
    }

    private static function secondsToWait(RateLimit $limit): int
    {
        return max(1, $limit->getRetryAfter()->getTimestamp() - time());
    }

    private function unavailable(): Response
    {
        return $this->render('crm/offer/unavailable.html.twig', response: new Response(status: Response::HTTP_NOT_FOUND));
    }
}
