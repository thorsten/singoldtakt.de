<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Stop;
use DateTimeImmutable;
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

    /**
     * Stops whose planned time (departure, else arrival) lies in [from, until).
     *
     * @return list<Stop>
     */
    public function findPlannedBetween(string $eva, DateTimeImmutable $from, DateTimeImmutable $until): array
    {
        /** @var list<Stop> */
        return $this
            ->createQueryBuilder('s')
            ->where('s.eva = :eva')
            ->andWhere(
                '(s.depPlanned >= :from AND s.depPlanned < :until)'
                . ' OR (s.depPlanned IS NULL AND s.arrPlanned >= :from AND s.arrPlanned < :until)',
            )
            ->setParameter('eva', $eva)
            ->setParameter('from', $from, 'datetime_immutable')
            ->setParameter('until', $until, 'datetime_immutable')
            ->getQuery()
            ->getResult();
    }
}
