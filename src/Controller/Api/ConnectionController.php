<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Connection\ConnectionStats;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Changes at Augsburg Hbf and Buchloe to and from München (docs/PLAN.md phase 7).
 */
#[Cache(maxage: 300, public: true)]
final readonly class ConnectionController
{
    public function __construct(
        private ConnectionStats $stats,
    ) {}

    #[Route('/api/connections', name: 'api_connections', methods: ['GET'])]
    public function __invoke(): JsonResponse
    {
        return new JsonResponse($this->stats->summary());
    }
}
