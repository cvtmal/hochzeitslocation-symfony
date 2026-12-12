<?php

declare(strict_types=1);

namespace App\Portal\Controller;

use App\Portal\Event\PackageRequested;
use App\Portal\Event\PortalEvents;
use App\Portal\Form\PackageRequestData;
use App\Portal\Form\PackageRequestFormFactory;
use App\Portal\Mailer\PortalMailer;
use App\Portal\Twig\OfferRequestExtension;
use App\Shared\Security\ClientIpKey;
use App\Shared\Uid\EntityId;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * `POST /fuer-locations/anfrage` (#67): a location asks for a paid package. Nothing is stored here: staff get a
 * mail, then `PackageRequested` is published, which the CRM records. The sender gets a 303 to a signed, constant
 * confirmation URL on the cached price page; an error re-renders that page with the values kept.
 *
 * The event comes only after the mail went out: a request nobody was told about must not look answered in the
 * CRM, and the sender is asked to try again.
 *
 * A filled honeypot gets the same 303 with nothing sent, so a bot learns nothing. The limiter counts only what
 * passed validation, so typos cost a person nothing.
 *
 * Never cached, never indexed, no session.
 */
final class OfferRequestController extends AbstractController
{
    private const HEADERS = ['X-Robots-Tag' => 'noindex, nofollow'];

    public function __construct(
        private readonly PackageRequestFormFactory $forms,
        private readonly RateLimiterFactoryInterface $portalPackageRequestLimiter,
        private readonly ClientIpKey $clientIpKey,
        private readonly PortalMailer $mailer,
        private readonly PortalEvents $events,
        private readonly UriSigner $signer,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route(path: ['de' => '/fuer-locations/anfrage'], name: 'portal_offer_request', methods: ['POST'])]
    public function __invoke(Request $request): Response
    {
        $form = $this->forms->create();
        $form->handleRequest($request);

        $honeypot = $form->get('website')->getData();
        if (\is_string($honeypot) && '' !== trim($honeypot)) {
            return $this->confirmation();
        }

        if (!$form->isSubmitted() || !$form->isValid()) {
            return $this->page($form, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $limit = $this->portalPackageRequestLimiter->create($this->clientIpKey->of($request))->consume();
        if (!$limit->isAccepted()) {
            $form->addError($this->error('offer.form.error.rate_limited'));
            $response = $this->page($form, Response::HTTP_TOO_MANY_REQUESTS);
            $response->headers->set('Retry-After', (string) max(1, $limit->getRetryAfter()->getTimestamp() - time()));

            return $response;
        }

        $data = $form->getData();
        \assert($data instanceof PackageRequestData);
        \assert(null !== $data->name && null !== $data->location && null !== $data->email && null !== $data->package);

        $sent = $this->mailer->sendPackageRequestNotice(
            $data->name,
            $data->location,
            $data->email,
            $data->phone,
            $data->package->label()->trans($this->translator),
            $data->message,
        );
        if (!$sent) {
            $form->addError($this->error('offer.form.error.not_sent'));

            return $this->page($form, Response::HTTP_SERVICE_UNAVAILABLE);
        }

        $this->events->packageRequested(new PackageRequested(
            EntityId::generate(),
            $data->name,
            $data->location,
            $data->email,
            $data->phone,
            $data->package->value,
            $data->message,
        ));

        return $this->confirmation();
    }

    private function error(string $key): FormError
    {
        return new FormError($this->translator->trans($key, [], 'portal'));
    }

    private function page(FormInterface $form, int $status): Response
    {
        return self::private($this->render('site/offer/show.html.twig', [
            'request_form' => $form->createView(),
        ], new Response(status: $status)));
    }

    /**
     * The fragment goes on after signing: UriSigner hashes it, and the browser does not send
     * it back, so a signed fragment could never be verified.
     */
    private function confirmation(): Response
    {
        $url = $this->generateUrl('portal_offer', OfferRequestExtension::confirmationQuery(), UrlGeneratorInterface::ABSOLUTE_URL);

        return self::private(new RedirectResponse($this->signer->sign($url).'#anfrage', Response::HTTP_SEE_OTHER));
    }

    private static function private(Response $response): Response
    {
        $response->headers->add(self::HEADERS);
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }
}
