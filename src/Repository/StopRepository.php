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

    /**
     * Earliest planned time of the station (arrival before departure): from when the collector has data for it.
     */
    public function earliestPlanned(string $eva): ?DateTimeImmutable
    {
        $value = $this
            ->createQueryBuilder('s')
            ->select('MIN(COALESCE(s.arrPlanned, s.depPlanned))')
            ->where('s.eva = :eva')
            ->setParameter('eva', $eva)
            ->getQuery()
            ->getSingleScalarResult();

        return is_string($value) ? new DateTimeImmutable($value, new \DateTimeZone('UTC')) : null;
    }

    /**
     * Departures that have not left yet: planned before until, actual (or planned) time not before now. Trains that
     * left late a moment ago still count while their actual time lies ahead; at most two hours back.
     *
     * @return list<Stop>
     */
    public function upcomingDepartures(string $eva, DateTimeImmutable $now, DateTimeImmutable $until, int $limit): array
    {
        /** @var list<Stop> */
        return $this
            ->createQueryBuilder('s')
            ->where('s.eva = :eva')
            ->andWhere('s.depPlanned >= :earliest AND s.depPlanned < :until')
            ->andWhere('COALESCE(s.depChanged, s.depPlanned) >= :now')
            ->setParameter('eva', $eva)
            ->setParameter('earliest', $now->modify('-2 hours'), 'datetime_immutable')
            ->setParameter('until', $until, 'datetime_immutable')
            ->setParameter('now', $now, 'datetime_immutable')
            ->orderBy('s.depPlanned')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }
}
