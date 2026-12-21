<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Train;
use App\Entity\TripRecord;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<TripRecord>
 */
final class TripRecordRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TripRecord::class);
    }

    /**
     * @return list<TripRecord> newest first
     */
    public function latestOf(Train $train, int $limit): array
    {
        /** @var list<TripRecord> */
        return $this
            ->createQueryBuilder('t')
            ->where('t.train = :train')
            ->setParameter('train', $train)
            ->orderBy('t.planned', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * First and last local day with trips: the period every rate refers to.
     *
     * @return array{from: ?string, until: ?string}
     */
    public function period(): array
    {
        /** @var array{first: DateTimeImmutable|string|null, last: DateTimeImmutable|string|null} $row */
        $row = $this
            ->createQueryBuilder('t')
            ->select('MIN(t.localDate) AS first, MAX(t.localDate) AS last')
            ->getQuery()
            ->getSingleResult();

        return ['from' => self::day($row['first']), 'until' => self::day($row['last'])];
    }

    private static function day(DateTimeImmutable|string|null $value): ?string
    {
        if ($value instanceof DateTimeImmutable) {
            return $value->format('Y-m-d');
        }

        return null === $value ? null : substr($value, 0, 10);
    }
}
