<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Train;
use App\Entity\TrainStat;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<TrainStat>
 */
final class TrainStatRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TrainStat::class);
    }

    /**
     * Station-wide rows of one dimension.
     *
     * @return list<TrainStat>
     */
    public function station(string $dimension): array
    {
        /** @var list<TrainStat> */
        return $this
            ->createQueryBuilder('s')
            ->where('s.train IS NULL')
            ->andWhere('s.dimension = :dimension')
            ->setParameter('dimension', $dimension)
            ->orderBy('s.bucket')
            ->getQuery()
            ->getResult();
    }

    /**
     * Rows of one train and one dimension.
     *
     * @return list<TrainStat>
     */
    public function ofTrain(Train $train, string $dimension): array
    {
        /** @var list<TrainStat> */
        return $this
            ->createQueryBuilder('s')
            ->where('s.train = :train')
            ->andWhere('s.dimension = :dimension')
            ->setParameter('train', $train)
            ->setParameter('dimension', $dimension)
            ->orderBy('s.bucket')
            ->getQuery()
            ->getResult();
    }

    /**
     * Overall row of every train, with the train loaded.
     *
     * @return list<TrainStat>
     */
    public function allTrains(): array
    {
        /** @var list<TrainStat> */
        return $this
            ->createQueryBuilder('s')
            ->addSelect('t')
            ->join('s.train', 't')
            ->where("s.dimension = 'all'")
            ->getQuery()
            ->getResult();
    }
}
