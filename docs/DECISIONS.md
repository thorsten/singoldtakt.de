# Entscheidungen

Abweichungen vom Plan (`docs/PLAN.md`) und Wahl zwischen Alternativen, jeweils mit Begründung.

## Vorlage: Singoldstrom von GitHub, Stand `d27b1ac` (Phase 0)

Das Repository von Singoldstrom lag in der Arbeitsumgebung nicht unter `/Volumes/Daten/htdocs/singoldstrom.de`.
Übernommen wurde deshalb der Stand von `github.com/thorsten/singoldstrom.de`, Commit `d27b1ac` vom 21.12.2026.
Spätere Verbesserungen dort (Hooks, CI, Deploy) sind nicht automatisch hier und müssen bei Bedarf nachgezogen werden.

## Gerüst: Fachliches entfernt, Querschnitt behalten (Phase 0)

Behalten: Kernel (UTC, Cache-Verzeichnis je Build), Token-Firewall für `/api/internal/*`, Migrations-Endpoint für den
Deploy, `DevNoCacheListener`, Twig-Hülle, Theme-Umschalter, Hooks, CI, Deploy, Makefile, Docker Compose, Mago, PHPUnit,
Playwright und Lighthouse. Entfernt: alles zu MaStR, Ladesäulen, Wetter, Netz, Szenario, Karten, Widget und Kiosk.

Vorerst weggelassen, weil die Platzhalterseite sie nicht braucht: Service Worker und Web-App-Manifest,
Vorschaubilder (`og:image`, kommt in Phase 6), Datenstand im Footer. `leaflet` ist aus den Abhängigkeiten
geflogen; `frontend/package-lock.json` wurde dafür neu erzeugt, die Versionen folgen den Bereichen in `package.json`.

## Sammler: Service, Console-Command und Cron-Endpoint (Phase 1)

Der Plan nennt den Endpoint `/api/internal/cron/timetable`. Die eigentliche Arbeit liegt in einem Service, den
zwei dünne Hüllen aufrufen: `bin/console app:timetable:collect` (lokal, Docker-Cron, Nachläufe von Hand) und der
Endpoint (all-inkl kann ohne SSH nur URLs per Cron aufrufen). So bleibt der Ablauf in beiden Wegen gleich und testbar.
Einen Zwischenbetrieb mit dem unveränderten `starter/` gibt es nicht (Entscheidung des Betreibers, 21.12.2026).

## Zwei Tokens wie bei Singoldstrom (Phase 0)

`CRON_TOKEN` steht als Query-Parameter in der Cron-URL und damit in Logs des KAS; `IMPORT_TOKEN` (Bearer-Header)
schützt Migration und Import. Getrennte Werte begrenzen den Schaden, falls die Cron-URL bekannt wird.

## Impressum und Datenschutz schon in Phase 0

Der Plan sieht beide Seiten in Phase 5 vor. Weil die Platzhalterseite schon in Phase 0 öffentlich erreichbar ist,
braucht sie ein Impressum (§ 5 DDG) und eine Datenschutzerklärung. Übernommen aus Singoldstrom und angepasst.
Kontaktadresse: `thorsten@singoldtakt.de`.

## Prüfen ohne Docker (Sandbox)

In der Arbeitsumgebung von Claude gibt es weder Docker noch MariaDB. Die Checks laufen dort mit `LOCAL=1`,
PHPUnit und `migrations-check` gegen SQLite (`DATABASE_URL=sqlite:///%kernel.project_dir%/var/data_test.db`,
`tests/bootstrap.php` lässt das zu), Playwright und Lighthouse mit dem Chromium des Systems (`CHROME_PATH`).
Gegen MariaDB prüft die CI.

## OpenBoards statt Timetables (Phase 1, Abweichung vom Plan)

Die DB-Timetables-Schnittstelle (Plan, Abschnitt 3.1) nimmt keine neuen Abos mehr an: DB InfraGO löst sie durch
**OpenBoards** ab (Kundeninformation KW 47/2026: OpenBoards live seit November 2026, rund sechs Monate Parallelbetrieb,
Abschaltung von Timetables voraussichtlich Mitte 2027). Im DB API Marketplace war Timetables am 21.12.2026 nicht mehr
abonnierbar. Entscheidung des Betreibers am 21.12.2026: Der Sammler nutzt OpenBoards.

Grundlage ist die Spezifikation `docs/OpenBoards-1.0.3.json` (aus dem Marketplace). Unterschiede zu Timetables:

- `POST /departures` und `POST /arrivals` mit JSON statt `GET /plan`, `/fchg`, `/rchg` mit XML.
- Jede Antwort enthält den aktuellen Stand je Zug: Sollzeit (`timeSchedule`), beste bekannte Zeit (`time`) und deren
  Quelle (`timeType`: SCHEDULE, PREVIEW, REAL). Plan und Änderungen müssen nicht mehr zusammengeführt werden.
- Ausfall (`cancelled`) und Zusatzhalt (`additional`) je Halt; Herkunft und Ziel der Fahrt in `journeyInfo`.
- Zeitfenster höchstens 8 Stunden, höchstens 50 Einträge je Verkehrsmittel; Abfragen bis 30 Tage zurück.
- Halt-ID ist die `journeyId`, gemeinsam für Abfahrt und Ankunft einer Fahrt an diesem Bahnhof.

Folgen für das Datenmodell (Migration noch nicht ausgeliefert, deshalb direkt angepasst): `stops.id` mit 128 Zeichen,
neue Spalten `arr_time_type` und `dep_time_type`. `platform_changed` enthält das aktuelle Gleis (bei OpenBoards immer
gesetzt), ein Gleiswechsel ist `platform_changed <> platform_planned`. `train_owner` ist der `operatorCode` der
Verwaltung. `raw_changes` behält den Namen aus dem Plan, speichert aber die Rohantworten beider Tafeln mit Spalte
`endpoint`.

Der Status (`c` Ausfall, `a` Zusatzhalt) wird für die Seite, die eine Antwort abdeckt, unverändert übernommen, auch
wenn er leer ist: So verschwindet ein zurückgenommener Ausfall wieder. Alle anderen Felder gilt weiter: Ein leerer
Wert überschreibt nie einen bekannten.

Offen: Lizenz von OpenBoards (die Spezifikation nennt keine), Verhalten der Zugarten (`transport.category`, z. B. ob
die BRB als „BRB“ erscheint), Gültigkeit von `journeyId` über den Tag hinaus, und ob das Archiv
`piebro/deutsche-bahn-data` nach dem Ende von Timetables weiterläuft.

## Zeiten in UTC statt Ortszeit (Phase 1)

Der Starter speichert Ortszeit (`DATETIME` in Europe/Berlin). Hier wird wie bei Singoldstrom in UTC gespeichert;
der Kernel setzt UTC als Standard, die Umrechnung in Ortszeit passiert erst in der API. So ist die doppelte Stunde
beim Wechsel auf die Winterzeit eindeutig. OpenBoards liefert Zeiten mit Offset, der Parser rechnet sie in UTC um.
Beim Archiv-Import (Phase 2) muss dieselbe Umrechnung gelten.

## Zeitfenster: drei Stunden zurück bis drei voraus (Phase 1)

Jeder Lauf fragt Abfahrts- und Ankunftstafel für `jetzt − 3 h` bis `jetzt + 3 h` ab, zwei Anfragen je Lauf. Die
zurückliegenden Stunden liefern die echten Zeiten (`REAL`) abgefahrener Züge, also die endgültige Verspätung; das
klärt den offenen Punkt, ob ein Zug nach der Abfahrt noch abrufbar ist. Sechs Stunden lassen Luft bis zur Grenze von
50 Einträgen je Verkehrsmittel; wird sie doch erreicht, meldet die Antwort das (`truncatedTransportTypes`), und der
Sammler schreibt eine Warnung ins Log. Lücken lassen sich bis 30 Tage zurück schließen:
`bin/console app:timetable:collect --from "2026-12-20 05:00" [--until …]` fragt in Schritten von sechs Stunden ab.
Einstellbar in `config/packages/singoldtakt.yaml`.

## Rohantworten beider Tafeln (Phase 1)

Beide Antworten jedes Laufs kommen komprimiert in `raw_changes`. Bei einem Lauf alle fünf Minuten sind das 576
Einträge am Tag; die Aufräumregel (Phase 6) begrenzt den Platz. Größe nach den ersten Tagen prüfen.

## Ziel bei Zügen, die hier enden (Phase 1, offener Punkt aus Abschnitt 10)

Im Archiv steht bei Zügen, die in Schwabmünchen enden, das Ziel „Schwabmünchen“; der Starter ließ es leer. OpenBoards
liefert Herkunft und Ziel der ganzen Fahrt (`journeyInfo.origin`, `journeyInfo.destination`), für einen Zug, der hier
endet, also Schwabmünchen. Damit ist die Behandlung einheitlich mit dem Archiv, ohne Sonderregel im Parser.

## Warnung bei veraltetem Sammler: Mail aus der App und Watchdog in GitHub Actions (Phase 1)

Jeder Lauf prüft, ob die letzte erfolgreiche Abfahrtstafel älter als 30 Minuten ist, und schickt dann eine
Warnmail (höchstens alle sechs Stunden, Muster von Singoldstrom). Das deckt Fehler der Schnittstelle ab
(Zugang abgelaufen, Limit, Ausfall), aber nicht den Ausfall des Cronjobs selbst: Läuft nichts, prüft auch nichts.
Dafür fragt `.github/workflows/watchdog.yml` alle 30 Minuten `/api/meta` ab und schlägt fehl, wenn der Sammler
veraltet ist; GitHub meldet fehlgeschlagene Läufe per Mail. Kein zusätzliches Secret nötig, weil `/api/meta`
öffentlich ist und nur Zeitpunkt und Status nennt. Aktiv erst mit der Repository-Variable `WATCHDOG=on`.

## Bahnhofsnummer: `8005444` ohne führende Null (Phase 1)

Die Nummer stammt aus `bahn.duckdb` (`SELECT DISTINCT eva FROM smue`) und steht dort als `08005444`. Der erste echte
Abruf am 21.12.2026 zeigte: OpenBoards nimmt `08005444` an, antwortet aber mit `8005444` (`meta.consideredStopPlaces`,
`evaNumber` jedes Zugs). Konfiguriert und gespeichert wird deshalb `8005444`. Der Archiv-Import (Phase 2) muss die
führende Null entfernen.

## Erster echter Abruf (Phase 1)

Abruf am 21.12.2026, 19:13 Uhr, Fenster eine Stunde zurück bis eine voraus: je neun Züge auf Abfahrts- und
Ankunftstafel, keine Kürzung. `transport.category` ist `RE` bzw. `BRB` (wie im Archiv), Linien `RE79` und `RB77`,
Betreiber (`operatorCode`) `DB` und `BRB`. Echte Zeiten (`timeType=REAL`) kommen mit Sekunden (z. B. 18:27:29);
gespeichert wird sekundengenau. Für die Pünktlichkeit (Abschnitt 5.1, „weniger als sechs Minuten“) heißt das: 5:59
Minuten gilt als pünktlich, 6:00 als zu spät. Ob die Auswertung (Phase 3) auf ganze Minuten abschneidet wie das
Archiv, ist dort zu entscheiden. Gekürzte Antworten liegen als `tests/Fixtures/openboards/real-*.json` im Repository.

## Parallele Läufe: keine Sperre (Phase 1)

Jede Anfrage hat 20 Sekunden Timeout, ein Lauf dauert also höchstens rund 40 Sekunden und damit weniger als der
Abstand der Cronjobs. Eine Sperre (symfony/lock) bringt deshalb wenig; überschneiden sich zwei Läufe doch, scheitert
höchstens das Einfügen eines neuen Halts am Primärschlüssel, und der nächste Lauf holt ihn nach.
