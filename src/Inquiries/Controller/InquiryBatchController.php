<?php

declare(strict_types=1);

namespace App\Inquiries\Controller;

use App\Inquiries\Command\ConfirmInquiryBatch;
use App\Inquiries\Command\DeliverInquiry;
use App\Inquiries\Command\SubmitInquiry;
use App\Inquiries\Event\InquiryEvents;
use App\Inquiries\Exception\EventDateInPast;
use App\Inquiries\Exception\GuestCountOutOfRange;
use App\Inquiries\Exception\InquiryNotAccepted;
use App\Inquiries\Form\FillTimeToken;
use App\Inquiries\Form\InquiryData;
use App\Inquiries\Form\InquiryFormFactory;
use App\Inquiries\ValueObject\DeliveryOutcome;
use App\Inquiries\ValueObject\SubmittedInquiry;
use App\Inquiries\ValueObject\VenueSelection;
use App\Shared\Exception\DomainException;
use App\Shared\Http\PublicCache;
use App\Shared\Security\ClientIpKey;
use App\Shared\Uid\EntityId;
use App\Venues\ReadModel\InquiryTarget;
use App\Venues\ReadModel\InquiryTargetQuery;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * `/anfrage` (#74): one inquiry to up to ten venues, chosen as `nr[]` venue numbers.
 *
 * GET shows the chosen venues as checkboxes inside the inquiry form, with a notice for any that
 * is gone or takes no inquiries; the same HTML for every visitor, so it is cached and reads no
 * cookie. POST mirrors `SubmitInquiryController`: honeypot, form and selection, fill time, the
 * limiter once for the whole batch, then one `SubmitInquiry` per venue with a shared batch id,
 * one `DeliverInquiry` per row, `InquirySubmitted` per new row, and one `ConfirmInquiryBatch`
 * for the couple. A selection that cannot be sent as it is (none, more than ten, an unknown,
 * unpublished or refusing venue) is a 422 that names what it can, and nothing is stored.
 *
 * A venue that stops taking inquiries between the check and its row, after other rows are
 * stored, is not refused: the batch goes on and the confirmation names it under `fehlt[]`.
 * The confirmation is a signed GET, cached, with venue numbers only.
 *
 * Every answer is noindex; every POST answer is `private, no-store`.
 */
final class InquiryBatchController extends AbstractController
{
    private const HEADERS = ['X-Robots-Tag' => 'noindex, nofollow'];

    /** How many posted numbers are looked up for a re-render at most; anything beyond is over the limit anyway. */
    private const LOOKUP_CAP = 100;

    public function __construct(
        private readonly InquiryTargetQuery $venues,
        private readonly InquiryFormFactory $forms,
        private readonly MessageBusInterface $commandBus,
        private readonly RateLimiterFactoryInterface $inquirySubmitLimiter,
        private readonly ClientIpKey $clientIpKey,
        private readonly FillTimeToken $fillTime,
        private readonly InquiryEvents $events,
        private readonly UriSigner $signer,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route(path: ['de' => '/anfrage'], name: 'inquiry_batch', methods: ['GET'])]
    public function show(Request $request): Response
    {
        $selection = VenueSelection::fromRaw($request->query->all()['nr'] ?? null);
        $found = $this->venues->byNumbers(\array_slice($selection->numbers(), 0, self::LOOKUP_CAP), $request->getLocale());
        $targets = array_values(array_filter($found, static fn (InquiryTarget $target): bool => $target->acceptsInquiries));
        $refusing = array_values(array_filter($found, static fn (InquiryTarget $target): bool => !$target->acceptsInquiries));
        $unavailable = \count($selection->numbers()) - \count($found) + ($selection->hasInvalid() ? 1 : 0);

        $response = $this->render('inquiries/batch.html.twig', [
            'form' => [] === $targets ? null : $this->forms->createBatch()->createView(),
            'targets' => $targets,
            'refusing' => array_map(static fn (InquiryTarget $target): string => $target->name, $refusing),
            'unavailable' => max(0, $unavailable),
            'over_limit' => \count($targets) > VenueSelection::MAX,
            'max' => VenueSelection::MAX,
        ]);
        $response->setCache(PublicCache::page());
        $response->headers->add(self::HEADERS);

        return $response;
    }

    #[Route(path: ['de' => '/anfrage'], name: 'inquiry_batch_submit', methods: ['POST'])]
    public function submit(Request $request): Response
    {
        $locale = $request->getLocale();
        $selection = VenueSelection::fromRaw($request->request->all()['nr'] ?? null);

        $form = $this->forms->createBatch();
        $form->handleRequest($request);

        $honeypot = $form->isSubmitted() ? $form->get('website')->getData() : null;
        if (\is_string($honeypot) && '' !== trim($honeypot)) {
            return $this->sent(\array_slice($selection->numbers(), 0, VenueSelection::MAX), []);
        }

        $found = $this->venues->byNumbers(\array_slice($selection->numbers(), 0, self::LOOKUP_CAP), $locale);
        $targets = array_filter($found, static fn (InquiryTarget $target): bool => $target->acceptsInquiries);

        if (!$form->isSubmitted()) {
            return $this->page($form, $targets, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $this->checkSelection($form, $selection, $found);
        if (!$form->isValid()) {
            return $this->page($form, $targets, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $started = $form->get('started')->getData();
        if (!$this->fillTime->isHuman(\is_string($started) ? $started : null)) {
            $form->addError($this->error('form.error.too_fast'));

            return $this->page($form, $targets, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $limit = $this->inquirySubmitLimiter->create($this->clientIpKey->of($request))->consume();
        if (!$limit->isAccepted()) {
            $form->addError($this->error('form.error.rate_limited'));
            $response = $this->page($form, $targets, Response::HTTP_TOO_MANY_REQUESTS);
            $response->headers->set('Retry-After', (string) max(1, $limit->getRetryAfter()->getTimestamp() - time()));

            return $response;
        }

        $data = $form->getData();
        \assert($data instanceof InquiryData);
        $batchId = EntityId::generate();
        /** @var array<int, SubmittedInquiry> $stored */
        $stored = [];
        $missing = [];
        foreach ($targets as $number => $target) {
            try {
                $inquiry = $this->commandBus->dispatch($this->command($data, $target, $locale, $batchId))->last(HandledStamp::class)?->getResult();
            } catch (HandlerFailedException $exception) {
                $domainException = array_values($exception->getWrappedExceptions(DomainException::class))[0] ?? throw $exception;
                if ([] !== $stored) {
                    // Rows are committed already: the rest still go out, and the confirmation names this one.
                    $missing[] = $number;
                    continue;
                }
                $this->addDomainError($form, $domainException, $exception, $target);
                if ($domainException instanceof InquiryNotAccepted) {
                    unset($targets[$number]);
                }

                return $this->page($form, $targets, Response::HTTP_UNPROCESSABLE_ENTITY);
            }
            \assert($inquiry instanceof SubmittedInquiry);
            $stored[$number] = $inquiry;
        }

        $failed = false;
        // In `finally` so that every stored inquiry is published, also on an unexpected delivery error.
        try {
            foreach ($stored as $inquiry) {
                $outcome = $this->commandBus->dispatch(new DeliverInquiry($inquiry->id))->last(HandledStamp::class)?->getResult();
                \assert($outcome instanceof DeliveryOutcome);
                $failed = $failed || !$outcome->venueMailSent;
            }
        } finally {
            foreach ($stored as $inquiry) {
                if (!$inquiry->isRepeat) {
                    $this->events->submitted($inquiry->id);
                }
            }
        }

        if ($failed) {
            $form->addError($this->error('batch.error.delivery_failed'));
            foreach ($missing as $number) {
                $form->addError($this->error('batch.error.not_accepting', ['name' => $targets[$number]->name]));
            }

            return $this->page($form, array_diff_key($targets, array_flip($missing)), Response::HTTP_SERVICE_UNAVAILABLE);
        }

        $this->commandBus->dispatch(new ConfirmInquiryBatch(array_values(array_map(static fn (SubmittedInquiry $inquiry): string => $inquiry->id, $stored))));

        return $this->sent(array_keys($stored), $missing);
    }

    #[Route(path: ['de' => '/anfrage/gesendet'], name: 'inquiry_batch_sent', methods: ['GET'])]
    #[Cache(public: true, smaxage: PublicCache::MISSING_TTL)]
    public function confirmation(Request $request): Response
    {
        if (!$this->signer->checkRequest($request)) {
            throw new NotFoundHttpException(headers: self::HEADERS);
        }

        $query = $request->query->all();
        $sent = VenueSelection::fromRaw($query['nr'] ?? null)->numbers();
        $missing = VenueSelection::fromRaw($query['fehlt'] ?? null)->numbers();
        $names = $this->venues->byNumbers(\array_slice([...$sent, ...$missing], 0, self::LOOKUP_CAP), $request->getLocale());

        $response = $this->render('inquiries/batch_sent.html.twig', [
            'sent' => array_values(array_intersect_key($names, array_flip($sent))),
            'sent_count' => \count($sent),
            'missing' => array_values(array_map(static fn (InquiryTarget $target): string => $target->name, array_intersect_key($names, array_flip($missing)))),
        ]);
        $response->setCache(PublicCache::page());
        $response->headers->add(self::HEADERS);

        return $response;
    }

    /**
     * D3: nothing is sent unless every ticked venue can be. The messages name a venue where the
     * lookup knows it; an unknown or unpublished number has no name to give.
     *
     * @param array<int, InquiryTarget> $found
     */
    private function checkSelection(FormInterface $form, VenueSelection $selection, array $found): void
    {
        if ($selection->hasInvalid()) {
            $form->addError($this->error('batch.error.invalid'));
        }
        if ($selection->isEmpty()) {
            if (!$selection->hasInvalid()) {
                $form->addError($this->error('batch.error.empty'));
            }

            return;
        }
        if ($selection->isOverLimit()) {
            $form->addError($this->error('batch.error.over_limit', ['max' => VenueSelection::MAX]));

            return;
        }

        $unknown = \count($selection->numbers()) - \count($found);
        if ($unknown > 0) {
            $form->addError($this->error('batch.error.unavailable', ['count' => $unknown]));
        }
        foreach ($found as $target) {
            if (!$target->acceptsInquiries) {
                $form->addError($this->error('batch.error.not_accepting', ['name' => $target->name]));
            }
        }
    }

    private function command(InquiryData $data, InquiryTarget $target, string $locale, string $batchId): SubmitInquiry
    {
        \assert(null !== $data->occasion && null !== $data->guests && null !== $data->message);
        \assert(null !== $data->firstName && null !== $data->lastName && null !== $data->email);

        return new SubmitInquiry(
            $target->id,
            $target->slug,
            $locale,
            $data->occasion->value,
            $data->guests,
            $data->eventDate?->format('Y-m-d'),
            $data->message,
            $data->firstName,
            $data->lastName,
            $data->email,
            $data->phone,
            $data->budget?->value,
            $batchId,
        );
    }

    /**
     * @throws HandlerFailedException when it wraps anything but this form's business rules
     */
    private function addDomainError(FormInterface $form, DomainException $domainException, HandlerFailedException $exception, InquiryTarget $target): void
    {
        match (true) {
            $domainException instanceof GuestCountOutOfRange => $form->get('guests')->addError($this->error('form.error.guests_range')),
            $domainException instanceof EventDateInPast => $form->get('eventDate')->addError($this->error('form.error.date_past')),
            $domainException instanceof InquiryNotAccepted => $form->addError($this->error('batch.error.not_accepting', ['name' => $target->name])),
            default => throw $exception,
        };
    }

    /**
     * @param array<string, string|int> $parameters
     */
    private function error(string $key, array $parameters = []): FormError
    {
        return new FormError($this->translator->trans($key, $parameters, 'inquiries'));
    }

    /**
     * P2: the re-render lists the venues that were ticked and can take the inquiry.
     *
     * @param array<int, InquiryTarget> $targets
     */
    private function page(FormInterface $form, array $targets, int $status): Response
    {
        return self::private($this->render('inquiries/batch.html.twig', [
            'form' => $form->createView(),
            'targets' => array_values($targets),
            'refusing' => [],
            'unavailable' => 0,
            'over_limit' => false,
            'max' => VenueSelection::MAX,
        ], new Response(status: $status)));
    }

    /**
     * @param list<int> $sent
     * @param list<int> $missing
     */
    private function sent(array $sent, array $missing): Response
    {
        $query = array_filter(['nr' => $sent, 'fehlt' => $missing], static fn (array $numbers): bool => [] !== $numbers);
        $url = $this->generateUrl('inquiry_batch_sent', $query, UrlGeneratorInterface::ABSOLUTE_URL);

        return self::private(new RedirectResponse($this->signer->sign($url), Response::HTTP_SEE_OTHER));
    }

    private static function private(Response $response): Response
    {
        $response->headers->add(self::HEADERS);
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }
}
