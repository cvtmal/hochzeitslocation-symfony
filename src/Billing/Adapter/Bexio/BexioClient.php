<?php

declare(strict_types=1);

namespace App\Billing\Adapter\Bexio;

use App\Billing\Exception\BillingNotConfigured;
use App\Billing\Exception\BillingRequestRefused;
use App\Billing\Exception\BillingUnavailable;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * One request to Bexio, and what its failures mean for a caller of the port.
 */
final class BexioClient
{
    private const int LONGEST_WAIT_SECONDS = 5;

    public function __construct(
        private readonly HttpClientInterface $bexioClient,
        private readonly BexioConfig $config,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @param array<array-key, mixed>|null $json
     *
     * @return array<array-key, mixed>
     */
    public function request(string $method, string $path, ?array $json = null): array
    {
        $token = $this->config->token();
        if ('' === $token) {
            throw BillingNotConfigured::missing('api_token');
        }

        [$status, $body, $reset] = $this->send($token, $method, $path, $json);

        // A 429 was not carried out, so this repeat is safe for a write too.
        if (429 === $status && ctype_digit($reset) && (int) $reset <= self::LONGEST_WAIT_SECONDS) {
            $this->clock->sleep((int) $reset);
            [$status, $body] = $this->send($token, $method, $path, $json);
        }

        $answer = json_decode($body, true);

        if ($status >= 200 && $status < 300) {
            return \is_array($answer) ? $answer : throw BillingUnavailable::because('The answer is not readable.');
        }

        $message = \is_array($answer) ? ($answer['message'] ?? null) : null;

        throw match (true) {
            401 === $status => BillingNotConfigured::tokenRefused(),
            403 === $status => BillingNotConfigured::rightMissing(),
            404 === $status => BillingRequestRefused::notFound(),
            429 === $status => BillingUnavailable::because('Too many requests.'),
            $status >= 400 && $status < 500 => BillingRequestRefused::because(\is_string($message) ? $message : 'HTTP '.$status),
            default => BillingUnavailable::because('HTTP '.$status),
        };
    }

    /**
     * @param array<array-key, mixed>|null $json
     *
     * @return array{int, string, string} status, body, seconds until Bexio accepts requests again ('' if not given)
     */
    private function send(#[\SensitiveParameter] string $token, string $method, string $path, ?array $json): array
    {
        $options = ['auth_bearer' => $token];

        if (null !== $json) {
            $options['json'] = $json;
        }

        try {
            $response = $this->bexioClient->request($method, $path, $options);

            return [
                $response->getStatusCode(),
                $response->getContent(false),
                $response->getHeaders(false)['ratelimit-reset'][0] ?? '',
            ];
        } catch (TransportExceptionInterface $exception) {
            throw BillingUnavailable::because('No answer.', $exception);
        }
    }
}
