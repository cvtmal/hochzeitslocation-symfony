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

        $reason = \is_array($answer) ? self::reason($answer) : '';

        throw match (true) {
            401 === $status => BillingNotConfigured::tokenRefused(),
            403 === $status => BillingNotConfigured::rightMissing(),
            404 === $status => BillingRequestRefused::notFound(),
            429 === $status => BillingUnavailable::because('Too many requests.'),
            $status >= 400 && $status < 500 => BillingRequestRefused::because('' === $reason ? 'HTTP '.$status : $reason),
            default => BillingUnavailable::because('HTTP '.$status),
        };
    }

    /**
     * Bexio's message, and what `errors` holds. The specification does not mention `errors`, so any nesting is read; a
     * name in front of a text, such as a field's, stays with it.
     *
     * @param array<array-key, mixed> $answer
     */
    private static function reason(array $answer): string
    {
        $message = $answer['message'] ?? null;
        $errors = \is_array($answer['errors'] ?? null) ? $answer['errors'] : [$answer['errors'] ?? null];

        return trim((\is_string($message) ? $message : '').' '.implode(' ', self::texts($errors)));
    }

    /**
     * @param array<array-key, mixed> $errors
     *
     * @return list<string>
     */
    private static function texts(array $errors, string $name = ''): array
    {
        $texts = [];
        foreach ($errors as $key => $error) {
            $of = \is_string($key) ? $key : $name;
            if (\is_array($error)) {
                $texts = [...$texts, ...self::texts($error, $of)];
            } elseif (\is_string($error) && '' !== trim($error)) {
                $texts[] = '' === $of ? trim($error) : $of.': '.trim($error);
            }
        }

        return $texts;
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
