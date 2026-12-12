<?php

declare(strict_types=1);

namespace App\Portal\Twig;

use App\Portal\Form\PackageRequestFormFactory;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\UriSigner;
use Twig\Attribute\AsTwigFunction;
use Twig\Environment;

/**
 * `{{ offer_request_form(form = null) }}` fills `#anfrage` on the price page (#67). It adds no query and no
 * session, and renders the same for every visitor, so the page stays cacheable (S10):
 *
 * - the confirmation on a signed `?anfrage=gesendet` (an unsigned or tampered flag gets the form);
 * - else the form: the bound one the POST passes in, or a fresh one.
 *
 * The flag is read from the main request, because the function reads no route.
 */
final class OfferRequestExtension
{
    private const FLAG = 'anfrage';
    private const FLAG_SENT = 'gesendet';

    public function __construct(
        private readonly PackageRequestFormFactory $forms,
        private readonly RequestStack $requests,
        private readonly UriSigner $signer,
    ) {
    }

    #[AsTwigFunction('offer_request_form', isSafe: ['html'])]
    public function offerRequestForm(Environment $twig, ?FormView $form = null): string
    {
        if ($this->isConfirmation()) {
            return $twig->render('site/offer/_confirmation.html.twig');
        }

        return $twig->render('site/offer/_form.html.twig', [
            'form' => $form ?? $this->forms->create()->createView(),
        ]);
    }

    /**
     * The query parameters of the confirmation link, for the controller that signs it.
     *
     * @return array{anfrage: string}
     */
    public static function confirmationQuery(): array
    {
        return [self::FLAG => self::FLAG_SENT];
    }

    private function isConfirmation(): bool
    {
        $request = $this->requests->getMainRequest();
        if (null === $request || self::FLAG_SENT !== ($request->query->all()[self::FLAG] ?? null)) {
            return false;
        }

        return $this->signer->checkRequest($request);
    }
}
