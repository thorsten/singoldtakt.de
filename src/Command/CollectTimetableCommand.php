<?php

declare(strict_types=1);

namespace App\Command;

use App\Timetable\CollectorRun;
use App\Timetable\TimetableCollector;
use DateTimeImmutable;
use Exception;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:timetable:collect',
    description: 'Fetch departure and arrival board from DB OpenBoards and store them (same as the cron endpoint)',
)]
final readonly class CollectTimetableCommand
{
    /** OpenBoards allows windows of at most 8 hours; 6 leaves room for the 50 entries per transport type */
    private const int STEP_HOURS = 6;

    public function __construct(
        private CollectorRun $run,
        private TimetableCollector $collector,
    ) {}

    public function __invoke(
        SymfonyStyle $io,
        #[Option(
            description: 'Close a gap: collect from this time (OpenBoards keeps 30 days), e.g. "2026-12-20 05:00"',
        )]
        ?string $from = null,
        #[Option(description: 'End of the gap, default now')]
        ?string $until = null,
    ): int {
        if (null !== $from) {
            return $this->backfill($io, $from, $until);
        }

        $result = $this->run->run();
        self::table($io, $result['results']);
        if ($result['stale']) {
            $io->warning('Kein erfolgreicher Abruf der Abfahrtstafel in der eingestellten Zeit; Warnmail ausgelöst.');

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }

    private function backfill(SymfonyStyle $io, string $from, ?string $until): int
    {
        try {
            $start = new DateTimeImmutable($from);
            $end = new DateTimeImmutable($until ?? 'now');
        } catch (Exception) {
            $io->error('Ungültige Zeitangabe.');

            return Command::INVALID;
        }

        $results = [];
        while ($start < $end) {
            $stepEnd = min($end, $start->modify(sprintf('+%d hours', self::STEP_HOURS)));
            $results = [...$results, ...$this->collector->collectWindow($start, $stepEnd)];
            $start = $stepEnd;
        }
        self::table($io, $results);

        $failed = array_filter($results, static fn(array $row): bool => 200 !== $row['status']);

        return [] === $failed ? Command::SUCCESS : Command::FAILURE;
    }

    /**
     * @param list<array{endpoint: string, status: int, stops: int, truncated: list<string>}> $results
     */
    private static function table(SymfonyStyle $io, array $results): void
    {
        $io->table(['Abfrage', 'Status', 'Züge', 'Abgeschnitten'], array_map(static fn(array $row): array => [
            $row['endpoint'],
            (string) $row['status'],
            (string) $row['stops'],
            implode(', ', $row['truncated']),
        ], $results));
    }
}
