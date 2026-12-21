<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Stop;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Stop>
 */
final class StopRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Stop::class);
    }

    /**
     * @param list<string> $ids
     *
     * @return array<string, Stop> keyed by stop id
     */
    public function findByIds(array $ids): array
    {
        if ([] === $ids) {
            return [];
        }

        $found = [];
        foreach ($this->findBy(['id' => $ids]) as $stop) {
            $found[$stop->id] = $stop;
        }

        return $found;
    }
}
