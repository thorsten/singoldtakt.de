<?php

declare(strict_types=1);

namespace App\Stats;

use App\Entity\TripRecord;
use App\History\StopHistory;
use App\History\Trip;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Rebuilds the trips of whole local days from stops and archive_stops (live wins) and assigns them to trains.
 * Rebuilding the same days again replaces their trips; trains are kept, so their ids stay stable.
 */
final readonly class TripBuilder
{
    private DateTimeZone $zone;

    public function __construct(
        private StopHistory $history,
        private TrainMatcher $matcher,
        private EntityManagerInterface $entityManager,
        #[Autowire('%app.timezone%')]
        string $timezone,
    ) {
        $this->zone = new DateTimeZone($timezone);
    }

    /**
     * @param DateTimeImmutable $from  first local day
     * @param DateTimeImmutable $until local day after the last one
     *
     * @return int number of trips written
     */
    public function rebuild(DateTimeImmutable $from, DateTimeImmutable $until): int
    {
        $from = $this->day($from);
        $until = $this->day($until);
        $this->entityManager
            ->createQuery('DELETE FROM ' . TripRecord::class . ' t WHERE t.localDate >= :from AND t.localDate < :until')
            ->setParameter('from', $from, 'date_immutable')
            ->setParameter('until', $until, 'date_immutable')
            ->execute();

        $utc = new DateTimeZone('UTC');
        $trips = Trip::group($this->history->between($from->setTimezone($utc), $until->setTimezone($utc)));
        foreach ($trips as $trip) {
            $this->entityManager->persist($this->record($trip));
        }
        $this->entityManager->flush();
        $this->entityManager->clear();
        $this->matcher->reset();

        return count($trips);
    }

    private function record(Trip $trip): TripRecord
    {
        $local = $trip->planned->setTimezone($this->zone);
        $type = $trip->trainType ?? '?';
        $time = $local->format('H:i');
        $train = $this->matcher->assign($trip->planned, $type, $trip->destination, $time, $trip->numbers);

        return new TripRecord(
            train: $train,
            planned: $trip->planned,
            localDate: new DateTimeImmutable($local->format('Y-m-d'), $this->zone),
            localMonth: $local->format('Y-m'),
            localTime: $time,
            weekday: (int) $local->format('N'),
            hour: (int) $local->format('G'),
            trainType: $type,
            destination: $trip->destination,
            direction: Direction::of($trip->destination),
            numbers: mb_substr(implode(',', $trip->numbers), 0, 120),
            delayMin: max(-999, min(9999, $trip->delayMin)),
            canceled: $trip->canceled,
            problem: $trip->isProblem(),
            parts: $trip->parts,
            source: $trip->live ? 'live' : 'archive',
        );
    }

    private function day(DateTimeImmutable $day): DateTimeImmutable
    {
        return new DateTimeImmutable($day->setTimezone($this->zone)->format('Y-m-d'), $this->zone);
    }
}
