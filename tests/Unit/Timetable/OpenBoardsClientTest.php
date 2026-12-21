<?php

declare(strict_types=1);

namespace App\Tests\Unit\Timetable;

use App\Timetable\OpenBoardsClient;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class OpenBoardsClientTest extends TestCase
{
    public function testPostsJsonWithCredentials(): void
    {
        $response = new MockResponse('{"departures": []}', ['http_code' => 200]);
        $client = new OpenBoardsClient(new MockHttpClient($response), 'https://api.test/v1', 'id-1', 'key-1');

        static::assertSame(
            ['status' => 200, 'body' => '{"departures": []}'],
            $client->post('/departures', ['stopPlaceOrStation' => ['evaNumbers' => ['8005444']]]),
        );
        static::assertSame('POST', $response->getRequestMethod());
        static::assertSame('https://api.test/v1/departures', $response->getRequestUrl());
        $options = $response->getRequestOptions();
        $headers = implode("\n", $options['headers']);
        static::assertStringContainsString('DB-Client-ID: id-1', $headers);
        static::assertStringContainsString('DB-Api-Key: key-1', $headers);
        static::assertStringContainsString('Content-Type: application/json', $headers);
        static::assertSame('{"stopPlaceOrStation":{"evaNumbers":["8005444"]}}', $options['body']);
    }

    public function testErrorStatusComesBackWithBody(): void
    {
        $client = new OpenBoardsClient(new MockHttpClient(new MockResponse('Not registered to plan', [
            'http_code' => 403,
        ])), 'https://api.test/v1', 'id', 'key');

        static::assertSame(['status' => 403, 'body' => 'Not registered to plan'], $client->post('/arrivals', []));
    }

    public function testNetworkErrorIsStatusZero(): void
    {
        $client = new OpenBoardsClient(
            new MockHttpClient(static fn(): never => throw new TransportException('timeout')),
            'https://api.test/v1',
            'id',
            'key',
        );

        static::assertSame(['status' => 0, 'body' => ''], $client->post('/departures', []));
    }
}
