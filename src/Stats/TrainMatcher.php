<?php

declare(strict_types=1);

namespace App\Stats;

use App\Entity\Train;
use App\Repository\TrainRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Recognises a train over time (docs/PLAN.md 5.3, docs/DECISIONS.md). A train is a fixed time of day: the planned time
 * may move by at most SHIFT_MINUTES (timetable change), and the train type must stay the same. Within that:
 *  1. a known number wins, even with another destination (trains that turn early on some days);
 *  2. otherwise the same destination (new number after a timetable change);
 *  3. otherwise it is a new train.
 * The number alone is not enough: the same number runs at 07:37 and 07:48 in parallel, and numbers of replacement
 * trains are reused for other trains. Among several candidates the one with the closest time wins.
 */
final class TrainMatcher
{
    public const int SHIFT_MINUTES = 5;

    /** @var list<Train>|null */
    private ?array $trains = null;

    public function __construct(
        private readonly TrainRepository $repository,
        private readonly EntityManagerInterface $entityManager,
    ) {}

    /**
     * Forgets the loaded trains, e.g. after the entity manager was cleared.
     */
    public function reset(): void
    {
        $this->trains = null;
    }

    /**
     * @param list<string> $numbers
     */
    public function find(string $type, ?string $destination, string $localTime, array $numbers): ?Train
    {
        return self::match($this->trains(), $type, $destination, $localTime, $numbers);
    }

    /**
     * Finds the train or creates it, and records the trip on it.
     *
     * @param list<string> $numbers
     */
    public function assign(
        DateTimeImmutable $planned,
        string $type,
        ?string $destination,
        string $localTime,
        array $numbers,
    ): Train {
        $train = $this->find($type, $destination, $localTime, $numbers);
        if (null === $train) {
            $train = new Train($type, $localTime, $destination, $planned);
            $this->entityManager->persist($train);
            $this->trains[] = $train;
        }
        $train->see($planned, $localTime, $destination, $numbers);

        return $train;
    }

    /**
     * @param list<Train> $trains
     * @param list<string> $numbers
     */
    public static function match(
        array $trains,
        string $type,
        ?string $destination,
        string $localTime,
        array $numbers,
    ): ?Train {
        $near = array_filter(
            $trains,
            static fn(Train $train): bool => (
                $train->trainType === $type
                && self::distance($train->localTime, $localTime) <= self::SHIFT_MINUTES
            ),
        );
        $byNumber = array_filter(
            $near,
            static fn(Train $train): bool => [] !== array_filter($numbers, $train->hasNumber(...)),
        );
        $byDestination = array_filter($near, static fn(Train $train): bool => $train->destination === $destination);

        return self::closest($byNumber, $localTime) ?? self::closest($byDestination, $localTime);
    }

    /**
     * Minutes between two times of day, across midnight (23:58 and 00:03 are 5 minutes apart).
     */
    public static function distance(string $a, string $b): int
    {
        $diff = abs(self::minuteOfDay($a) - self::minuteOfDay($b));

        return min($diff, 1440 - $diff);
    }

    /**
     * @param array<array-key, Train> $trains
     */
    private static function closest(array $trains, string $localTime): ?Train
    {
        $best = null;
        foreach ($trains as $train) {
            if (
                null !== $best
                && self::distance($train->localTime, $localTime) >= self::distance($best->localTime, $localTime)
            ) {
                continue;
            }
            $best = $train;
        }

        return $best;
    }

    private static function minuteOfDay(string $time): int
    {
        [$hour, $minute] = array_map(intval(...), explode(':', $time . ':0'));

        return ($hour * 60) + $minute;
    }

    /**
     * @return list<Train>
     */
    private function trains(): array
    {
        return $this->trains ??= $this->repository->findAll();
    }
}
