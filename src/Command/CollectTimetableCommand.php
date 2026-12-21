<?php

declare(strict_types=1);

namespace App\Command;

use App\Timetable\CollectorRun;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:timetable:collect',
    description: 'Fetch planned timetable and changes from DB Timetables and store them (same as the cron endpoint)',
)]
final readonly class CollectTimetableCommand
{
    public function __construct(
        private CollectorRun $run,
    ) {}

    public function __invoke(SymfonyStyle $io): int
    {
        $result = $this->run->run();

        $io->table(['Abfrage', 'Status', 'Halte'], array_map(static fn(array $row): array => [
            $row['endpoint'],
            (string) $row['status'],
            (string) $row['stops'],
        ], $result['results']));
        if ($result['stale']) {
            $io->warning('Kein erfolgreicher Abruf der Änderungen in der eingestellten Zeit; Warnmail ausgelöst.');

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }
}
