<?php

declare(strict_types=1);

namespace App\Portal\Twig;

use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\UriSigner;
use Twig\Attribute\AsTwigFunction;

/**
 * `{{ backlink_sent() }}` (#84): true on the signed `?gesendet=1` the partner form's POST redirects to, so /backlink
 * shows the thanks and the embed codes there instead of the form. An unsigned or tampered flag gets the form. It adds
 * no query and no session, so the page stays cacheable (S10), as `OfferRequestExtension` does for the price page.
 *
 * The flag is read from the main request, because the function reads no route.
 */
final class BacklinkExtension
{
    private const string FLAG = 'gesendet';
    private const string FLAG_SENT = '1';

    public function __construct(
        private readonly RequestStack $requests,
        private readonly UriSigner $signer,
    ) {
    }

    #[AsTwigFunction('backlink_sent')]
    public function backlinkSent(): bool
    {
        $request = $this->requests->getMainRequest();
        if (null === $request || self::FLAG_SENT !== ($request->query->all()[self::FLAG] ?? null)) {
            return false;
        }

        return $this->signer->checkRequest($request);
    }

    /**
     * The query parameters of the confirmation link, for the controller that signs it.
     *
     * @return array{gesendet: string}
     */
    public static function confirmationQuery(): array
    {
        return [self::FLAG => self::FLAG_SENT];
    }
}
