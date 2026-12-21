# Feste API-Antworten für Tests

Echte Antworten der eigenen API, keine erfundenen Werte. Erzeugt am 21.12.2026 aus einer lokalen Datenbank mit:

- den 13 Archivmonaten 11/2025 bis 11/2026 aus `bahn.duckdb` (`make archive-export`, `make archive-import`,
  `bin/console app:stats:rebuild --until=2026-11`), also denselben Zeilen wie auf dem Server;
- der echten, ungekürzten Abfahrtstafel von OpenBoards vom 21.12.2026, 19:13 Uhr (`make samples`), als Live-Halte
  eingelesen. Uhr der Abfrage: 21.12.2026, 19:13 Uhr Ortszeit (18:13 UTC), deshalb ist `current` der Abend.

`trains-worst.json` ist `/api/trains/{id}` des ersten Zugs der Rangliste (RE 07:00 nach Augsburg, lokale ID 388).
Vitest (`src/test/api.ts`) und der Testserver (`e2e/server.mjs`) lesen dieselben Dateien. Ändert sich die Form einer
Antwort, die Dateien neu erzeugen statt sie von Hand anzupassen.
