<?php

declare(strict_types=1);

namespace App\Stats;

use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Replaces what one Flipnote board shows (https://flipnote.laravel.cloud/llms.txt). The token may
 * update boards only. Without a board ID and a token nothing is sent.
 */
final class FlipnoteClient
{
    private const int SECONDS_PER_SCREEN = 8;

    public function __construct(
        private readonly HttpClientInterface $flipnoteClient,
        private readonly string $boardId,
        #[\SensitiveParameter]
        private readonly string $token,
    ) {
    }

    public function isConfigured(): bool
    {
        return '' !== $this->boardId && '' !== $this->token;
    }

    /**
     * @param list<list<string>> $screens
     *
     * @throws \Symfony\Contracts\HttpClient\Exception\ExceptionInterface
     */
    public function publish(array $screens): void
    {
        $this->flipnoteClient->request('POST', '/api/boards/'.rawurlencode($this->boardId), [
            'auth_bearer' => $this->token,
            'json' => ['messages' => $screens, 'seconds' => self::SECONDS_PER_SCREEN],
        ])->getContent();
    }
}
