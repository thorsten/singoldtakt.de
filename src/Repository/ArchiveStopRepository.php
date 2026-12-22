<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ArchiveStop;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ArchiveStop>
 */
final class ArchiveStopRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ArchiveStop::class);
    }

    /**
     * @param list<string> $ids
     *
     * @return array<string, ArchiveStop> keyed by id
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
     * @return list<ArchiveStop>
     */
    public function findPlannedBetween(string $eva, DateTimeImmutable $from, DateTimeImmutable $until): array
    {
        /** @var list<ArchiveStop> */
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
     * Latest planned time of the station in the archive: how far the archive reaches.
     */
    public function latestPlanned(string $eva): ?DateTimeImmutable
    {
        $value = $this
            ->createQueryBuilder('s')
            ->select('MAX(COALESCE(s.depPlanned, s.arrPlanned))')
            ->where('s.eva = :eva')
            ->setParameter('eva', $eva)
            ->getQuery()
            ->getSingleScalarResult();

        return is_string($value) ? new DateTimeImmutable($value, new \DateTimeZone('UTC')) : null;
    }
}
