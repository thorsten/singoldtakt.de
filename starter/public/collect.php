<?php

declare(strict_types=1);

/**
 * Singoldtakt-Sammler.
 *
 * Aufruf per Cronjob: https://singoldtakt.de/collect.php?token=<CRON_TOKEN>
 * Jeder Lauf holt den Sollfahrplan für die Stunden um jetzt herum und alle bekannten Änderungen
 * und schreibt beides in die Tabelle `stops`. Mehrfaches Ausführen ist unschädlich.
 */

use Singoldtakt\TimetableParser;

require __DIR__ . '/../src/TimetableParser.php';
$config = require __DIR__ . '/../config.php';

header('Content-Type: text/plain; charset=utf-8');

if (!hash_equals((string) $config['cron_token'], (string) ($_GET['token'] ?? ''))) {
    http_response_code(403);
    exit("forbidden\n");
}

const API_BASE = 'https://apis.deutschebahn.com/db-api-marketplace/apis/timetables/v1';
const COLUMNS = [
    'id', 'eva', 'train_type', 'train_number', 'train_owner', 'line', 'origin', 'destination',
    'platform_planned', 'platform_changed', 'arr_planned', 'arr_changed', 'arr_status',
    'dep_planned', 'dep_changed', 'dep_status',
];

$pdo = new PDO($config['db_dsn'], $config['db_user'], $config['db_pass'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);
$pdo->exec("SET time_zone = 'Europe/Berlin'");

$parser = new TimetableParser();
$eva = (string) $config['eva'];
$now = new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin'));

// 1. Sollfahrplan: letzte Stunde bis zwei Stunden voraus. Die Scheiben ändern sich nicht,
//    der erneute Abruf kostet nur vier Anfragen und spart eine Merkliste.
for ($offset = -1; $offset <= 2; $offset++) {
    $slot = $now->modify(sprintf('%+d hour', $offset));
    $endpoint = sprintf('/plan/%s/%s/%s', $eva, $slot->format('ymd'), $slot->format('H'));
    [$status, $body] = fetch($endpoint, $config);
    $stops = $status === 200 ? $parser->parse($body, $eva) : [];
    upsert($pdo, $stops, $eva);
    logFetch($pdo, $endpoint, $status, count($stops), strlen($body));
}

// 2. Alle bekannten Änderungen: neue Zeiten, Gleiswechsel, Ausfälle.
$endpoint = '/fchg/' . $eva;
[$status, $body] = fetch($endpoint, $config);
$stops = $status === 200 ? $parser->parse($body, $eva) : [];
upsert($pdo, $stops, $eva);
logFetch($pdo, $endpoint, $status, count($stops), strlen($body));

if ($status === 200 && ($config['keep_raw'] ?? true)) {
    $stmt = $pdo->prepare('INSERT INTO raw_changes (eva, body_gz) VALUES (?, ?)');
    $stmt->bindValue(1, $eva);
    $stmt->bindValue(2, gzcompress($body, 9), PDO::PARAM_LOB);
    $stmt->execute();
}

echo "ok\n";

/**
 * @param array<string, mixed> $config
 *
 * @return array{0: int, 1: string}
 */
function fetch(string $endpoint, array $config): array
{
    $ch = curl_init(API_BASE . $endpoint);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => [
            'DB-Client-Id: ' . $config['db_client_id'],
            'DB-Api-Key: ' . $config['db_api_key'],
            'Accept: application/xml',
        ],
    ]);
    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);

    return [$status, is_string($body) ? $body : ''];
}

/**
 * Schreibt Halte so, dass vorhandene Werte nie durch leere überschrieben werden: Der Sollfahrplan
 * kennt Zugart und Planzeiten, die Änderungsabfrage oft nur die neuen Zeiten.
 *
 * @param list<array<string, string|null>> $stops
 */
function upsert(PDO $pdo, array $stops, string $eva): void
{
    if ($stops === []) {
        return;
    }

    $updates = [];
    foreach (COLUMNS as $col) {
        if ($col !== 'id') {
            $updates[] = sprintf('%1$s = COALESCE(VALUES(%1$s), %1$s)', $col);
        }
    }
    $sql = sprintf(
        'INSERT INTO stops (%s) VALUES (%s) ON DUPLICATE KEY UPDATE %s, updated_at = NOW()',
        implode(', ', COLUMNS),
        implode(', ', array_fill(0, count(COLUMNS), '?')),
        implode(', ', $updates),
    );
    $stmt = $pdo->prepare($sql);

    $pdo->beginTransaction();
    foreach ($stops as $stop) {
        $stop['eva'] ??= $eva;
        $stmt->execute(array_map(static fn (string $col): ?string => $stop[$col] ?? null, COLUMNS));
    }
    $pdo->commit();
}

function logFetch(PDO $pdo, string $endpoint, int $status, int $stops, int $bytes): void
{
    $pdo->prepare('INSERT INTO fetch_log (endpoint, http_status, stops, bytes) VALUES (?, ?, ?, ?)')
        ->execute([$endpoint, $status, $stops, $bytes]);
}
