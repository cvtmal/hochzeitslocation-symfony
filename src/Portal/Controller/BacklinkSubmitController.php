<?php

declare(strict_types=1);

namespace App\Portal\Controller;

use App\Portal\Exception\InvalidPartnerLogo;
use App\Portal\Form\PartnerSubmissionData;
use App\Portal\Form\PartnerSubmissionFormFactory;
use App\Portal\Twig\BacklinkExtension;
use App\Shared\Security\ClientIpKey;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * `POST /backlink/einreichen` (#84, R-50): a partner sends name, website, e-mail, category, region and logo. The
 * submission is stored as `submitted` with its logo run through the image pipeline; staff decide later. The sender
 * gets a 303 to the signed, constant confirmation URL on the cached page, which shows the embed codes; an error
 * re-renders the page with the values kept (the file input cannot keep its file).
 *
 * A filled honeypot gets the same 303 with nothing stored, so a bot learns nothing. The limiter counts only what
 * passed validation, so typos cost a person nothing. A logo type the handler refuses although the form let it
 * through is a 422 on the logo field, never a 500.
 *
 * Never cached, never indexed, no session.
 */
final class BacklinkSubmitController extends AbstractController
{
    private const array HEADERS = ['X-Robots-Tag' => 'noindex, nofollow'];

    public function __construct(
        private readonly PartnerSubmissionFormFactory $forms,
        private readonly RateLimiterFactoryInterface $portalPartnerSubmitLimiter,
        private readonly ClientIpKey $clientIpKey,
        private readonly MessageBusInterface $commandBus,
        private readonly UriSigner $signer,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route(path: ['de' => '/backlink/einreichen'], name: 'portal_backlink_submit', methods: ['POST'])]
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

        $limit = $this->portalPartnerSubmitLimiter->create($this->clientIpKey->of($request))->consume();
        if (!$limit->isAccepted()) {
            $form->addError($this->error('backlink.form.error.rate_limited', 'portal'));
            $response = $this->page($form, Response::HTTP_TOO_MANY_REQUESTS);
            $response->headers->set('Retry-After', (string) max(1, $limit->getRetryAfter()->getTimestamp() - time()));

            return $response;
        }

        $data = $form->getData();
        \assert($data instanceof PartnerSubmissionData);

        try {
            $this->commandBus->dispatch($data->toCommand());
        } catch (HandlerFailedException $failure) {
            if ([] === $failure->getWrappedExceptions(InvalidPartnerLogo::class)) {
                throw $failure;
            }
            $form->get('logo')->addError($this->error('partner_submission.logo.type', 'validators'));

            return $this->page($form, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->confirmation();
    }

    private function error(string $key, string $domain): FormError
    {
        return new FormError($this->translator->trans($key, [], $domain));
    }

    private function page(FormInterface $form, int $status): Response
    {
        return self::private($this->render('site/backlink/index.html.twig', [
            'partner_form' => $form->createView(),
        ], new Response(status: $status)));
    }

    /**
     * The fragment goes on after signing: UriSigner hashes it, and the browser does not send
     * it back, so a signed fragment could never be verified.
     */
    private function confirmation(): Response
    {
        $url = $this->generateUrl('portal_backlink', BacklinkExtension::confirmationQuery(), UrlGeneratorInterface::ABSOLUTE_URL);

        return self::private(new RedirectResponse($this->signer->sign($url).'#'.PartnerSubmissionFormFactory::SECTION, Response::HTTP_SEE_OTHER));
    }

    private static function private(Response $response): Response
    {
        $response->headers->add(self::HEADERS);
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }
}
