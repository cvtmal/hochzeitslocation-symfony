<?php

declare(strict_types=1);

namespace App\Contributions\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Nothing below /einladung/ is cached or indexed (R-88), error responses included. The priority puts it after the
 * session listener (-1000), which would otherwise overwrite Cache-Control.
 */
#[AsEventListener(event: KernelEvents::RESPONSE, priority: -1010)]
final class PersonalPageHeadersListener
{
    public function __invoke(ResponseEvent $event): void
    {
        // Decoded, as the router compares it.
        if (!$event->isMainRequest() || !str_starts_with(rawurldecode($event->getRequest()->getPathInfo()), '/einladung/')) {
            return;
        }

        $headers = $event->getResponse()->headers;
        $headers->set('Cache-Control', 'no-store, private');
        $headers->set('X-Robots-Tag', 'noindex, nofollow');
        // Our own pages get the full address by default, and the log prints it for a dead link clicked here. The origin
        // is enough for the CSRF check.
        $headers->set('Referrer-Policy', 'strict-origin');
    }
}
