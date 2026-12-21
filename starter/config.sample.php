<?php

// Als config.php kopieren und ausfüllen. config.php gehört nicht ins Repository.

return [
    // Zugang aus dem DB API Marketplace (Anwendung anlegen, Timetables abonnieren)
    'db_client_id' => '',
    'db_api_key' => '',

    // Bahnhofsnummer von Schwabmünchen: SELECT DISTINCT eva FROM smue; in bahn.duckdb
    'eva' => '',

    // MariaDB bei all-inkl
    'db_dsn' => 'mysql:host=localhost;dbname=;charset=utf8mb4',
    'db_user' => '',
    'db_pass' => '',

    // Langes Zufallstoken für den Cronjob-Aufruf, z. B. aus: openssl rand -hex 32
    'cron_token' => '',

    // Rohantworten der Änderungsabfrage mitspeichern (empfohlen für die ersten Wochen)
    'keep_raw' => true,
];
