<?php

declare(strict_types=1);

namespace App\Command;

use App\Archive\ArchiveImportRun;
use JsonException;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Local counterpart of /api/internal/import/archive: imports files written by scripts/archive_export.py.
 */
#[AsCommand(name: 'app:archive:import', description: 'Import archive exports (JSON) into archive_stops')]
final readonly class ImportArchiveCommand
{
    public function __construct(
        private ArchiveImportRun $import,
    ) {}

    /**
     * @param list<string> $files
     */
    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'JSON files written by scripts/archive_export.py')]
        array $files,
    ): int {
        $rows = [];
        $failed = false;
        foreach ($files as $file) {
            ['result' => $result, 'trips' => $trips] = $this->import->run(self::read($file));
            $failed = $failed || !$result->isSuccess();
            $rows[] = [
                basename($file),
                $result->month ?? '',
                $result->inserted,
                $result->updated,
                $result->skipped,
                $trips,
                $result->message ?? '',
            ];
        }
        $io->table(['Datei', 'Monat', 'Neu', 'Aktualisiert', 'Übersprungen', 'Fahrten', 'Hinweis'], $rows);

        return $failed ? Command::FAILURE : Command::SUCCESS;
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function read(string $file): array
    {
        $content = is_file($file) ? file_get_contents($file) : false;
        if (false === $content) {
            return [];
        }
        try {
            $data = json_decode($content, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return [];
        }

        return is_array($data) ? $data : [];
    }
}
