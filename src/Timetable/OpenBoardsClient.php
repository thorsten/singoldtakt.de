<?php

declare(strict_types=1);

namespace App\Timetable;

use SensitiveParameter;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Calls the DB OpenBoards API. Never throws: a network error or timeout comes back as status 0, so the collector
 * can log it and carry on.
 */
class OpenBoardsClient
{
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        #[Autowire('%app.openboards.base_uri%')]
        private readonly string $baseUri,
        #[Autowire(env: 'DB_CLIENT_ID')]
        #[SensitiveParameter]
        private readonly string $clientId,
        #[Autowire(env: 'DB_API_KEY')]
        #[SensitiveParameter]
        private readonly string $apiKey,
    ) {}

    /**
     * @param array<string, mixed> $body
     *
     * @return array{status: int, body: string}
     */
    public function post(string $path, array $body): array
    {
        try {
            $response = $this->httpClient->request('POST', $this->baseUri . $path, [
                'timeout' => 20,
                'json' => $body,
                'headers' => [
                    'DB-Client-ID' => $this->clientId,
                    'DB-Api-Key' => $this->apiKey,
                    'Accept' => 'application/vnd.de.db.ris+json, application/json',
                ],
            ]);

            return ['status' => $response->getStatusCode(), 'body' => $response->getContent(false)];
        } catch (ExceptionInterface) {
            return ['status' => 0, 'body' => ''];
        }
    }
}
