<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Monitoring\CollectorHealth;
use DateTimeInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Basic facts about the deployment and the collector. The deploy workflow uses it as smoke test, the watchdog
 * workflow checks `collector.stale`.
 */
final readonly class MetaController
{
    public function __construct(
        private CollectorHealth $health,
        #[Autowire(env: 'default::APP_BUILD_ID')]
        private ?string $buildId,
    ) {}

    #[Route('/api/meta', name: 'api_meta', methods: ['GET'])]
    public function __invoke(): JsonResponse
    {
        $lastSuccess = $this->health->lastSuccess();
        $response = new JsonResponse([
            'name' => 'Singoldtakt',
            'build' => null === $this->buildId || '' === $this->buildId ? null : $this->buildId,
            'collector' => [
                'lastSuccess' => $lastSuccess?->format(DateTimeInterface::ATOM),
                'stale' => $this->health->isStale(),
                'staleAfterMinutes' => $this->health->staleAfterMinutes(),
            ],
        ]);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
