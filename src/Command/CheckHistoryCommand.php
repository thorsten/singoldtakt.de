<?php

declare(strict_types=1);

namespace App\Command;

use App\History\StopHistory;
use App\History\Tally;
use App\History\Trip;
use App\History\TripStats;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Exception;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Recounts the figures of docs/PLAN.md section 6 from the database (live and archive, live wins), as a plausibility
 * check for the import. Read only.
 */
#[AsCommand(name: 'app:history:check', description: 'Recount trips and problem rates per month, direction and train')]
final readonly class CheckHistoryCommand
{
    public function __construct(
        private StopHistory $history,
        private TripStats $stats,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        #[Autowire('%app.timezone%')]
        private string $timezone,
    ) {}

    public function __invoke(
        SymfonyStyle $io,
        #[Option(description: 'First month (YYYY-MM)')]
        string $from = '2025-11',
        #[Option(description: 'Last month (YYYY-MM), default the previous month')]
        ?string $until = null,
        #[Option(description: 'Least number of trips for the ranking')]
        int $minTrips = 50,
    ): int {
        $zone = new DateTimeZone($this->timezone);
        $until ??= $this->clock->now()->setTimezone($zone)->modify('first day of previous month')->format('Y-m');
        $start = self::month($from, $zone);
        $end = self::month($until, $zone);
        if (null === $start || null === $end || $end < $start) {
            $io->error('Monate im Format YYYY-MM angeben, --until nicht vor --from.');

            return Command::INVALID;
        }

        $trips = [];
        for ($month = $start; $month <= $end; $month = $month->modify('first day of next month')) {
            $next = $month->modify('first day of next month');
            $utc = new DateTimeZone('UTC');
            $stops = $this->history->between($month->setTimezone($utc), $next->setTimezone($utc));
            array_push($trips, ...Trip::group($stops));
            $this->entityManager->clear();
        }

        $total = $this->stats->total($trips);
        $io->title(sprintf('%s bis %s: %d Fahrten', $from, $until, $total->trips));
        $io->table(['Gesamt', 'Fahrten', 'Problem', 'Ausfall'], [self::row('alle', $total)]);
        $io->table(['Monat', 'Fahrten', 'Problem', 'Ausfall'], self::rows($this->stats->byMonth($trips)));
        $io->table(['Richtung', 'Fahrten', 'Problem', 'Ausfall'], self::rows($this->stats->byDirectionAndType($trips)));
        $ranking = $this->stats->ranking($trips, $minTrips, 10);
        $io->table(['Zug', 'Fahrten', 'Problem', 'Ausfall'], self::rows($ranking));

        $worst = array_key_first($ranking);
        if (null !== $worst) {
            $io->table([$worst, 'Fahrten', 'Problem', 'Ausfall'], self::rows($this->stats->weekdays($trips, $worst)));
        }

        return Command::SUCCESS;
    }

    private static function month(string $value, DateTimeZone $zone): ?DateTimeImmutable
    {
        if (1 !== preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value)) {
            return null;
        }
        try {
            return new DateTimeImmutable($value . '-01 00:00', $zone);
        } catch (Exception) {
            return null;
        }
    }

    /**
     * @param array<string, Tally> $tallies
     *
     * @return list<list<string>>
     */
    private static function rows(array $tallies): array
    {
        $rows = [];
        foreach ($tallies as $label => $tally) {
            $rows[] = self::row($label, $tally);
        }

        return $rows;
    }

    /**
     * @return list<string>
     */
    private static function row(string $label, Tally $tally): array
    {
        return [
            $label,
            number_format($tally->trips, 0, ',', '.'),
            number_format($tally->problemRate(), 1, ',', '.') . ' %',
            number_format($tally->cancelRate(), 1, ',', '.') . ' %',
        ];
    }
}
