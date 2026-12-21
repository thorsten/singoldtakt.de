<?php

declare(strict_types=1);

namespace App\Command;

use App\Timetable\TimetableClient;
use DateTimeZone;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Saves real answers of the API (plan of the current and the next hour, all changes) as files, the raw material
 * for the test fixtures. Writes nothing to the database.
 */
#[AsCommand(
    name: 'app:timetable:fetch-samples',
    description: 'Save raw answers of DB Timetables (plan and changes) as XML files, e.g. for test fixtures',
)]
final readonly class FetchSamplesCommand
{
    public function __construct(
        private TimetableClient $client,
        private ClockInterface $clock,
        #[Autowire('%app.station.eva%')]
        private string $eva,
        #[Autowire('%app.timezone%')]
        private string $timezone,
    ) {}

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'Target directory')]
        string $directory = 'var/timetables',
        #[Argument(description: 'Station number (EVA), default from the configuration')]
        ?string $eva = null,
    ): int {
        $eva ??= $this->eva;
        $now = $this->clock->now()->setTimezone(new DateTimeZone($this->timezone));
        $paths = [
            sprintf('/plan/%s/%s/%s', $eva, $now->format('ymd'), $now->format('H')),
            sprintf(
                '/plan/%s/%s/%s',
                $eva,
                $now->modify('+1 hour')->format('ymd'),
                $now->modify('+1 hour')->format('H'),
            ),
            '/fchg/' . $eva,
            '/rchg/' . $eva,
        ];

        $filesystem = new Filesystem();
        $filesystem->mkdir($directory);
        $failed = false;
        foreach ($paths as $path) {
            $answer = $this->client->get($path);
            $file = sprintf(
                '%s/%s-%s.xml',
                $directory,
                $now->format('Ymd-Hi'),
                trim(str_replace('/', '-', $path), '-'),
            );
            $filesystem->dumpFile($file, $answer['body']);
            $io->writeln(sprintf(
                '%s  HTTP %d  %d Bytes  %s',
                $path,
                $answer['status'],
                strlen($answer['body']),
                $file,
            ));
            $failed = $failed || 200 !== $answer['status'];
        }

        return $failed ? Command::FAILURE : Command::SUCCESS;
    }
}
