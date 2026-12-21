<?php

declare(strict_types=1);

namespace App\Tests\Unit\Timetable;

use App\Timetable\TimetableClient;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class TimetableClientTest extends TestCase
{
    public function testSendsCredentialsAndReturnsStatusAndBody(): void
    {
        $response = new MockResponse('<timetable/>', ['http_code' => 200]);
        $client = new TimetableClient(new MockHttpClient($response), 'https://api.test/v1', 'id-1', 'key-1');

        static::assertSame(['status' => 200, 'body' => '<timetable/>'], $client->get('/fchg/8005444'));
        static::assertSame('GET', $response->getRequestMethod());
        static::assertSame('https://api.test/v1/fchg/8005444', $response->getRequestUrl());
        $headers = implode("\n", $response->getRequestOptions()['headers']);
        static::assertStringContainsString('DB-Client-Id: id-1', $headers);
        static::assertStringContainsString('DB-Api-Key: key-1', $headers);
        static::assertStringContainsString('Accept: application/xml', $headers);
    }

    public function testErrorStatusComesBackWithBody(): void
    {
        $client = new TimetableClient(new MockHttpClient(new MockResponse('quota', [
            'http_code' => 429,
        ])), 'https://api.test/v1', 'id', 'key');

        static::assertSame(['status' => 429, 'body' => 'quota'], $client->get('/fchg/1'));
    }

    public function testNetworkErrorIsStatusZero(): void
    {
        $client = new TimetableClient(
            new MockHttpClient(static fn(): never => throw new TransportException('timeout')),
            'https://api.test/v1',
            'id',
            'key',
        );

        static::assertSame(['status' => 0, 'body' => ''], $client->get('/fchg/1'));
    }
}
