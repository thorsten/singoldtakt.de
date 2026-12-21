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

    /** Time of the last change request that answered with 200: the measure for "collector is alive". */
    public function lastSuccessfulChanges(): ?DateTimeImmutable
    {
        $log = $this
            ->createQueryBuilder('f')
            ->where('f.endpoint LIKE :changes')
            ->andWhere('f.httpStatus = 200')
            ->setParameter('changes', '/fchg/%')
            ->orderBy('f.fetchedAt', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        return $log instanceof FetchLog ? $log->fetchedAt : null;
    }
}
