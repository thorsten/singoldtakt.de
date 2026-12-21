<?php

declare(strict_types=1);

namespace App\Monitoring;

use App\Entity\RawChange;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Deletes raw answers of OpenBoards older than app.collector.raw_keep_days (docs/PLAN.md phase 6). They are a safety
 * net for parser errors; stops and trips keep everything the pages need.
 */
final readonly class RawChangePruner
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        #[Autowire('%app.collector.raw_keep_days%')]
        private int $keepDays,
    ) {}

    /**
     * @return int rows deleted
     */
    public function prune(): int
    {
        $before = $this->clock->now()->modify(sprintf('-%d days', $this->keepDays));

        return (int) $this->entityManager
            ->createQuery('DELETE FROM ' . RawChange::class . ' r WHERE r.fetchedAt < :before')
            ->setParameter('before', $before, 'datetime_immutable')
            ->execute();
    }
}
