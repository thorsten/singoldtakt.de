# Feste API-Antworten für Tests

Echte Antworten der eigenen API, keine erfundenen Werte. Erzeugt am 21.12.2026 aus einer lokalen Datenbank mit:

- den 13 Archivmonaten 11/2025 bis 11/2026 aus `bahn.duckdb` (`make archive-export`, `make archive-import`,
  `bin/console app:stats:rebuild --until=2026-11`), also denselben Zeilen wie auf dem Server;
- der echten, ungekürzten Abfahrtstafel von OpenBoards vom 21.12.2026, 19:13 Uhr (`make samples`), als Live-Halte
  eingelesen. Uhr der Abfrage: 21.12.2026, 19:13 Uhr Ortszeit (18:13 UTC), deshalb ist `current` der Abend.

`trains-worst.json` ist `/api/trains/{id}` des ersten Zugs der Rangliste (RE 07:00 nach Augsburg, lokale ID 388).
Vitest (`src/test/api.ts`) und der Testserver (`e2e/server.mjs`) lesen dieselben Dateien. Ändert sich die Form einer
Antwort, die Dateien neu erzeugen statt sie von Hand anzupassen.

`connections.json` ist `/api/connections` mit den echten Abfahrts- und Ankunftstafeln von Schwabmünchen und Augsburg
Hbf vom 21.12.2026, 22:51 Uhr (`var/samples`), abgefragt mit der Uhr auf 22.12.2026, 01:30 Uhr. Die Proben enden um
23:51 Uhr; den späten Zügen aus München fehlt deshalb der Anschluss („kein Zug“), im Betrieb reicht der Sammler weiter.


`trains-worst.json` hat seit dem 22.12.2026 das Feld `buffer`. Es ist mit `DelayBuffer` aus denselben 13 Archivmonaten
erzeugt (Mindestzahl 50 wie in Produktion) und in die vorhandene Datei eingefügt; die übrigen Felder sind unverändert.
Die 380 gefahrenen und 5 ausgefallenen Fahrten ergeben die 385 aus `total`.

`review-2026.json` ist `/api/review/2026` aus denselben 13 Archivmonaten, erzeugt am 22.12.2026. Weil das Jahr noch
läuft und der Dezember noch nicht im Archiv liegt, antwortet die API in Wirklichkeit mit `pending`. Für die freigegebene Fassung hat ein Wegwerfskript die
Schritte von `YearReview::of()` ohne die Freigabeprüfung ausgeführt, mit der Mindestzahl von 50 Fahrten wie in
Produktion. Alle Zahlen stammen aus echten Fahrten von Januar bis November 2026; der Dezember steht deshalb als Lücke
darin. Nach dem Import des Dezembers neu erzeugen.
