<?php

declare(strict_types=1);

namespace App\Timetable;

use SensitiveParameter;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Calls the DB Timetables API. Never throws: a network error or timeout comes back as status 0, so the collector
 * can log it and carry on.
 */
class TimetableClient
{
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        #[Autowire('%app.timetables.base_uri%')]
        private readonly string $baseUri,
        #[Autowire(env: 'DB_CLIENT_ID')]
        #[SensitiveParameter]
        private readonly string $clientId,
        #[Autowire(env: 'DB_API_KEY')]
        #[SensitiveParameter]
        private readonly string $apiKey,
    ) {}

    /**
     * @return array{status: int, body: string}
     */
    public function get(string $path): array
    {
        try {
            $response = $this->httpClient->request('GET', $this->baseUri . $path, [
                'timeout' => 20,
                'headers' => [
                    'DB-Client-Id' => $this->clientId,
                    'DB-Api-Key' => $this->apiKey,
                    'Accept' => 'application/xml',
                ],
            ]);

            return ['status' => $response->getStatusCode(), 'body' => $response->getContent(false)];
        } catch (ExceptionInterface) {
            return ['status' => 0, 'body' => ''];
        }
    }
}
