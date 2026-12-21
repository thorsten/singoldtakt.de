<?php

declare(strict_types=1);

namespace App\Archive;

use DateTimeImmutable;

/**
 * Outcome of one archive import. Success means at least one row was written.
 */
final class ImportResult
{
    public function __construct(
        public readonly ?string $month = null,
        public int $inserted = 0,
        public int $updated = 0,
        public readonly int $skipped = 0,
        public ?string $message = null,
        /** Earliest and latest planned time of the written rows (UTC) */
        public ?DateTimeImmutable $firstPlanned = null,
        public ?DateTimeImmutable $lastPlanned = null,
    ) {}

    public function cover(?DateTimeImmutable $planned): void
    {
        if (null === $planned) {
            return;
        }
        $this->firstPlanned = null === $this->firstPlanned ? $planned : min($this->firstPlanned, $planned);
        $this->lastPlanned = null === $this->lastPlanned ? $planned : max($this->lastPlanned, $planned);
    }

    public static function failed(string $message): self
    {
        return new self(message: $message);
    }

    public function withMessage(string $message): self
    {
        $this->message = $message;

        return $this;
    }

    public function isSuccess(): bool
    {
        return ($this->inserted + $this->updated) > 0;
    }

    /**
     * @return array{status: string, month: ?string, inserted: int, updated: int, skipped: int, message: ?string}
     */
    public function toArray(): array
    {
        return [
            'status' => $this->isSuccess() ? 'ok' : 'failed',
            'month' => $this->month,
            'inserted' => $this->inserted,
            'updated' => $this->updated,
            'skipped' => $this->skipped,
            'message' => $this->message,
        ];
    }
}
