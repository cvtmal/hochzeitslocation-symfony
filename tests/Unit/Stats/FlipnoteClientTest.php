<?php

declare(strict_types=1);

namespace App\Tests\Unit\Stats;

use App\Stats\FlipnoteClient;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Exception\ClientException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class FlipnoteClientTest extends TestCase
{
    public function test_publish_sends_the_screens_to_the_board_with_the_token(): void
    {
        $response = new MockResponse('{}');
        $client = new FlipnoteClient(new MockHttpClient($response, 'https://flipnote.test'), 'abc', 'secret');

        $client->publish([['A', 'B']]);

        self::assertSame('POST', $response->getRequestMethod());
        self::assertSame('https://flipnote.test/api/boards/abc', $response->getRequestUrl());
        self::assertContains('Authorization: Bearer secret', $response->getRequestOptions()['headers']);
        self::assertSame('{"messages":[["A","B"]],"seconds":8}', $response->getRequestOptions()['body']);
    }

    public function test_publish_throws_when_flipnote_refuses(): void
    {
        $client = new FlipnoteClient(new MockHttpClient(new MockResponse('', ['http_code' => 401]), 'https://flipnote.test'), 'abc', 'wrong');

        $this->expectException(ClientException::class);

        $client->publish([['A']]);
    }

    public function test_without_board_or_token_it_is_not_configured(): void
    {
        self::assertFalse((new FlipnoteClient(new MockHttpClient(), '', 'secret'))->isConfigured());
        self::assertFalse((new FlipnoteClient(new MockHttpClient(), 'abc', ''))->isConfigured());
        self::assertTrue((new FlipnoteClient(new MockHttpClient(), 'abc', 'secret'))->isConfigured());
    }
}
