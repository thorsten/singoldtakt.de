<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\FetchLog;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<FetchLog>
 */
final class FetchLogRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, FetchLog::class);
    }

    /** Time of the last departure board that answered with 200: the measure for "collector is alive". */
    public function lastSuccessfulBoard(): ?DateTimeImmutable
    {
        $log = $this
            ->createQueryBuilder('f')
            ->where('f.endpoint = :endpoint')
            ->andWhere('f.httpStatus = 200')
            ->setParameter('endpoint', '/departures')
            ->orderBy('f.fetchedAt', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $log instanceof FetchLog ? $log->fetchedAt : null;
    }

    /**
     * Times of the successful departure boards since a moment, oldest first.
     *
     * @return list<DateTimeImmutable>
     */
    public function successfulBoardsSince(DateTimeImmutable $since): array
    {
        /** @var list<array{fetchedAt: DateTimeImmutable}> $rows */
        $rows = $this
            ->createQueryBuilder('f')
            ->select('f.fetchedAt')
            ->where('f.endpoint = :endpoint')
            ->andWhere('f.httpStatus = 200')
            ->andWhere('f.fetchedAt >= :since')
            ->setParameter('endpoint', '/departures')
            ->setParameter('since', $since, 'datetime_immutable')
            ->orderBy('f.fetchedAt', 'ASC')
            ->getQuery()
            ->getResult();

        return array_map(static fn(array $row): DateTimeImmutable => $row['fetchedAt'], $rows);
    }

    /**
     * All requests since a moment, for the counts per day.
     *
     * @return list<FetchLog>
     */
    public function since(DateTimeImmutable $since): array
    {
        /** @var list<FetchLog> */
        return $this
            ->createQueryBuilder('f')
            ->where('f.fetchedAt >= :since')
            ->setParameter('since', $since, 'datetime_immutable')
            ->orderBy('f.fetchedAt', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
