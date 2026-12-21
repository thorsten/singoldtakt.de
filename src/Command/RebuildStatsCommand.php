<?php

declare(strict_types=1);

namespace App\Command;

use App\Stats\StatsUpdater;
use DateTimeImmutable;
use DateTimeZone;
use Exception;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Rebuilds trips and train_stats for whole months, e.g. after changing the counting rules.
 */
#[AsCommand(name: 'app:stats:rebuild', description: 'Rebuild trips (joined parts, recognised trains) and train_stats')]
final readonly class RebuildStatsCommand
{
    public function __construct(
        private StatsUpdater $updater,
        private ClockInterface $clock,
        #[Autowire('%app.timezone%')]
        private string $timezone,
    ) {}

    public function __invoke(
        SymfonyStyle $io,
        #[Option(description: 'First month (YYYY-MM)')]
        string $from = '2025-11',
        #[Option(description: 'Last month (YYYY-MM), default the current month')]
        ?string $until = null,
    ): int {
        $zone = new DateTimeZone($this->timezone);
        $until ??= $this->clock->now()->setTimezone($zone)->format('Y-m');
        $start = self::month($from, $zone);
        $end = self::month($until, $zone);
        if (null === $start || null === $end || $end < $start) {
            $io->error('Monate im Format YYYY-MM angeben, --until nicht vor --from.');

            return Command::INVALID;
        }

        $result = $this->updater->rebuildMonths($start, $end->modify('first day of next month'));
        $io->success(sprintf('%d Fahrten, %d Zeilen in train_stats', $result['trips'], $result['stats']));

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
}
