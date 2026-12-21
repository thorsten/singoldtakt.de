<?php

declare(strict_types=1);

namespace App\Command;

use App\Timetable\OpenBoardsClient;
use DateTimeInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Saves real answers of OpenBoards (departure and arrival board, one hour back to one hour ahead) as files, the raw
 * material for the test fixtures. Writes nothing to the database.
 */
#[AsCommand(
    name: 'app:timetable:fetch-samples',
    description: 'Save raw answers of DB OpenBoards (departures and arrivals) as JSON files, e.g. for test fixtures',
)]
final readonly class FetchSamplesCommand
{
    public function __construct(
        private OpenBoardsClient $client,
        private ClockInterface $clock,
        #[Autowire('%app.station.eva%')]
        private string $eva,
    ) {}

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'Target directory')]
        string $directory = 'var/samples',
        #[Argument(description: 'Station number (EVA), default from the configuration')]
        ?string $eva = null,
        #[Option(description: 'Transport types, comma separated, e.g. REGIONAL_TRAIN,CITY_TRAIN (default: all rail)')]
        string $types = '',
        #[Option(description: 'Number of via stops per journey (default of the API: 3)')]
        ?int $via = null,
    ): int {
        $eva ??= $this->eva;
        $now = $this->clock->now();
        $body = [
            'stopPlaceOrStation' => ['evaNumbers' => [$eva], 'boardConfigurations' => ['NONE']],
            'timeWindow' => [
                'timeStart' => $now->modify('-1 hour')->format(DateTimeInterface::ATOM),
                'timeEnd' => $now->modify('+1 hour')->format(DateTimeInterface::ATOM),
            ],
            'maxEntriesPerTransportType' => 50,
            'languages' => ['deu'],
        ];
        if ('' !== $types) {
            $body['transportTypes'] = array_values(array_filter(array_map(trim(...), explode(',', $types))));
        }
        if (null !== $via) {
            $body['maxViaStops'] = $via;
        }

        $filesystem = new Filesystem();
        $filesystem->mkdir($directory);
        $failed = false;
        foreach (['/departures', '/arrivals'] as $path) {
            $answer = $this->client->post($path, $body);
            $file = sprintf('%s/%s-%s-%s.json', $directory, $now->format('Ymd-Hi'), $eva, trim($path, '/'));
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
