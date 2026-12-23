<?php

declare(strict_types=1);

namespace App\Tests\Unit\Migrations;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The test database is built from the mapping, so a lost migration would go unnoticed there.
 * Each schema change that already shipped must stay in exactly one migration.
 */
final class MigrationsTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function statements(): iterable
    {
        yield 'stops' => ['CREATE TABLE stops'];
        yield 'fetch log' => ['CREATE TABLE fetch_log'];
        yield 'raw changes' => ['CREATE TABLE raw_changes'];
        yield 'archive stops' => ['CREATE TABLE archive_stops'];
        yield 'trains' => ['CREATE TABLE trains'];
        yield 'trips' => ['CREATE TABLE trips'];
        yield 'train stats' => ['CREATE TABLE train_stats'];
        yield 'average delay' => ['ALTER TABLE train_stats ADD delay_sum'];
        yield 'departure seen at' => ['ALTER TABLE stops ADD dep_seen_at'];
    }

    #[DataProvider('statements')]
    public function testStatementLivesInExactlyOneMigration(string $statement): void
    {
        $files = glob(__DIR__ . '/../../../src/Migrations/Version*.php');
        static::assertIsArray($files);
        $matches = array_filter($files, static fn(string $file): bool => str_contains(
            (string) file_get_contents($file),
            $statement,
        ));

        static::assertCount(1, $matches, $statement);
    }
}
