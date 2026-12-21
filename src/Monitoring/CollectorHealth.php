<?php

declare(strict_types=1);

namespace App\Monitoring;

use App\Repository\FetchLogRepository;
use DateTimeImmutable;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Is the collector alive? Measured by the last change request (fchg) that answered with 200.
 */
final readonly class CollectorHealth
{
    public function __construct(
        private FetchLogRepository $fetchLog,
        private ClockInterface $clock,
        #[Autowire('%app.collector.stale_after_minutes%')]
        private int $staleAfterMinutes,
    ) {}

    public function lastSuccess(): ?DateTimeImmutable
    {
        return $this->fetchLog->lastSuccessfulChanges();
    }

    public function isStale(): bool
    {
        $last = $this->lastSuccess();
        if (null === $last) {
            return true;
        }

        return ($this->clock->now()->getTimestamp() - $last->getTimestamp()) > ($this->staleAfterMinutes * 60);
    }

    public function staleAfterMinutes(): int
    {
        return $this->staleAfterMinutes;
    }
}
