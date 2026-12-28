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

## Archiv in eigener Tabelle `archive_stops` (Phase 2)

Das Archiv kommt aus DB Timetables, seine Halt-IDs (`<Fahrt>-<JJMMTTHHMM>-<Halt-Nr.>`) teilt der Sammler (OpenBoards,
`journeyId`) nicht, und die Felder unterscheiden sich (`delay_in_min`, Ausfall je Seite als Wahrheitswert). Deshalb
eine eigene Tabelle statt einer Spalte `source` in `stops`. Schlüssel ist die Archiv-ID, ein erneuter Import desselben
Monats aktualisiert die Zeilen. Zeiten werden aus Ortszeit (Europe/Berlin) nach UTC umgerechnet, die Bahnhofsnummer
ohne führende Null gespeichert. Alle Zugarten werden übernommen, auch Bus, RB und DZ: Die Zahlen aus Abschnitt 6
zählen sie mit (rund 100 von 29.564 Fahrten). Ob die Seite sie zeigt, entscheidet Phase 3.

## Live gewinnt, Archiv füllt Lücken (Phase 2)

`StopHistory` liest beide Tabellen. Eine Archivzeile zählt nur, wenn der Sammler keinen Halt mit derselben Zugnummer
und Planzeit (Abfahrt, sonst Ankunft) hat. Archivzeilen werden nicht untereinander abgeglichen: Vom 13. bis 15.10.2026
führt das Archiv BRB-Fahrten doppelt (zwei Fahrt-IDs, oft eine davon ausgefallen). Die Voranalyse hat sie als zwei
Zugteile gezählt; ein Abgleich innerhalb des Archivs hätte den nicht ausgefallenen Teil verworfen und die Quote im
Oktober von 12,6 auf 12,9 % gehoben.

## Zählweise schon in Phase 2 (Phase 2)

Der Meilenstein verlangt, die Zahlen aus Abschnitt 6 aus der Datenbank zu reproduzieren. Dafür braucht es die Regeln
aus 5.1 und 5.2, also ein Stück Phase 3: `Trip::group` fasst Zugteile mit gleicher Planzeit, Zugart und gleichem
Ziel zusammen (Verspätung als Maximum, Ausfall nur, wenn alle Teile ausfallen), `TripStats` zählt nach Monat,
Richtung, Zug und Wochentag. Gespeichert wird noch nichts, `trips` und `train_stats` bleiben Phase 3.
Die Regeln wurden an `bahn.duckdb` abgelesen und dort gegengeprüft: `zuege` lässt sich aus `smue` zeilengenau
nachbauen. Planzeit ist die Abfahrt, sonst die Ankunft. Verspätung ist letzte bekannte Zeit minus Planzeit in ganzen
Minuten; beim Sammler werden Sekunden abgeschnitten (5:59 zählt als 5). Richtung Augsburg heißt Ziel „Augsburg Hbf“,
alles andere gilt als Süden, auch Züge, die in Schwabmünchen enden.

## Ein Exportskript für beide Wege (Phase 2)

`scripts/archive_export.py` (Python mit DuckDB) liest dieselben Spalten entweder aus `bahn.duckdb` (Erstbefüllung,
lokal) oder aus der Parquet-Datei eines Monats auf Hugging Face (monatlicher Workflow) und schreibt je Monat eine
JSON-Datei. DuckDB liest im Parquet nur die nötigen Spalten. Ein PHP-Weg hätte eine Parquet-Bibliothek gebraucht.
Das Skript ist nicht mit PHPUnit getestet; geprüft wurde es gegen `bahn.duckdb` und gegen eine lokal aus `smue`
geschriebene Parquet-Datei. Der Abruf von Hugging Face selbst ist in der Sandbox gesperrt und erst im ersten Lauf
des Workflows geprüft.

## Prüfung gegen Abschnitt 6 (Phase 2, Meilenstein)

Alle 13 Monate aus `bahn.duckdb` exportiert, in eine lokale SQLite-Datenbank importiert und mit
`bin/console app:history:check --until=2026-11` gezählt: 29.564 Fahrten, 15,4 % Problemquote, 1,0 % Ausfälle,
11/2025 21,5 %, 11/2026 10,9 %, nach Augsburg BRB 9,5 % und RE 29,9 %, nach Süden BRB 10,4 % und RE 14,4 %, die
Rangliste und 07:00 nach Wochentag wie in Abschnitt 6. Der Umweg über UTC ändert nichts. Gegen MariaDB auf dem Server
ist die Prüfung noch offen.

## Ein Zug ist eine feste Uhrzeit (Phase 3, Abschnitt 5.3)

Die 13 Monate zeigen: Nummern bleiben über den Fahrplanwechsel meist gleich, die Planzeit rückt um eine bis zwei
Minuten (RE 57411: 09:29, ab 14.12.2025 09:30). Dieselbe Nummer fährt aber auch parallel zu zwei Zeiten (BRB 62733 um
07:37 und um 07:48), an manchen Tagen ein kürzeres Ziel (RE 57410 nach Kempten oder Buchloe), und Nummern von
Ersatzzügen werden für andere Züge wiederverwendet (98923 bei einem RE um 07:00 und einer BRB um 09:48). Ein erster
Versuch mit „Nummer zuerst, bis 30 Minuten Abstand“ hat 07:37 und 07:48 zu einem Zug verschmolzen (39,7 % fielen auf
28,7 %). Deshalb: Ein Zug ist eine Uhrzeit, die Planzeit darf höchstens 5 Minuten wandern, die Zugart bleibt gleich.
Innerhalb davon gewinnt eine bekannte Nummer (auch mit anderem Ziel), sonst das gleiche Ziel, sonst ist es ein neuer
Zug. Angezeigt werden Zeit und Ziel der letzten Fahrt. Abweichung von 5.3: Die Nummer allein reicht nicht.
Ergebnis: 193 Züge, davon 92 mit mindestens 50 Fahrten. Die acht auffälligsten Züge sind dieselben wie in
Abschnitt 6; wo die Planzeit um eine Minute gewandert ist, zählen beide Fahrpläne zusammen (09:30 RE: 42,1 % statt
39,0 % nur für 09:30).

## trips, trains und train_stats (Phase 3)

`trips` wird je Ortstag neu gebaut (alte Fahrten des Tages löschen, aus `stops` und `archive_stops` neu
zusammenfassen), `trains` bleibt bestehen, damit die IDs in `/zug/{id}` stabil sind. Neu gebaut wird im ersten
Cronlauf eines Tages (gestern und vorgestern), nach jedem Archiv-Import (die Tage des Imports) und mit
`app:stats:rebuild`. `train_stats` wird danach jedes Mal ganz neu gerechnet (reines SQL, für 30.000 Fahrten schnell):
je Zug gesamt, nach Wochentag und Monat; für den Bahnhof gesamt, nach Wochentag, Monat, Stunde und Zugart je
Richtung. Quoten beziehen sich auf den ganzen gespeicherten Zeitraum, jede Antwort nennt ihn (`period`).

## Rangliste und Abfahrtstafel (Phase 3)

Die Quote eines Zugs erscheint erst ab 50 Fahrten (`app.stats.min_trips`), damit ein Zug mit drei Fahrten nicht mit
100 % oben steht. In der Rangliste stehen nur Züge, die in den letzten 60 Tagen gefahren sind
(`app.stats.active_days`), alte Fahrpläne fallen so heraus. Die Abfahrtstafel zeigt die nächsten drei Stunden, höchstens
zwölf Abfahrten, auch Züge, die planmäßig schon weg sind, aber verspätet noch nicht. Quoten kommen als Prozent mit
einer Nachkommastelle, die Zählwerte stehen daneben.

## Stundenwerte für das ganze Jahr (Phase 3)

Neu gerechnet über 11/2025 bis 11/2026 nach dem Zusammenfassen der Zugteile: Spitzen um 7 Uhr (27,7 %), 21 Uhr
(30,3 %) und 23 Uhr (49,9 %), am wenigsten um 12 und 14 Uhr (5,2 und 5,5 %). Die „1 bis 3 % mittags“ aus Abschnitt 6
galten nur für 11/2026 vor dem Zusammenfassen.

## `/api/hero` liefert Zahlen, keine Sätze (Phase 3)

Der Referenz-Entwurf (`docs/design/`) zeigt je Tageszeit eine Zahl, eine Überschrift und einen Text. Der Endpunkt
liefert für alle vier Tageszeiten die Zahlen, aus denen die Sätze gebaut werden, und welche Tageszeit gerade ist;
die Sätze mit ihren Schwellen sind Phase 4 (Oberfläche). Morgens der schlechteste Zug zwischen 5 und 10 Uhr und
sein schlechtester Wochentag, mittags die Stundenwerte von 10 bis 16 Uhr und die beste Stunde, abends der
schlechteste Zug zwischen 16 und 22 Uhr und der letzte bessere Zug in derselben Richtung bis eine Stunde davor
(„Die BRB davor ist die sichere Wahl“), nachts die zwei schlechtesten Züge. Mit den echten Daten: 07:00 RE 61,3 %,
mittwochs 79,6 %; mittags 12 Uhr mit 5,2 %; abends 21:04 RE 50,0 %, davor 20:48 BRB 9,8 %; nachts 23:04 RE 53,9 % und
23:53 RE Memmingen 48,0 %. Der Entwurf zeigt mittags „1 %“ aus dem November 2026; übers Jahr ist die beste Stunde
5,2 %, die Mittagsfassung im Kopf muss das in Phase 4 tragen.

## Mittlere Verspätung (Phase 3)

Der Entwurf nennt „werktags im Schnitt 9 bis 12 Minuten zu spät“. `train_stats` zählt dafür die Summe der
Verspätungen und die Zahl der gefahrenen (nicht ausgefallenen) Fahrten; die API gibt `avgDelay` in Minuten mit
einer Nachkommastelle. Ausgefallene Fahrten zählen nicht mit, verfrühte mit negativem Wert. 07:00 RE: 9,3 Minuten
im Schnitt, mittwochs 11,6.

## Diagramme ohne Recharts (Phase 4)

Der Plan nennt Recharts wie bei Singoldstrom. Der Entwurf zeigt aber nur einfache Balken und Säulen ohne Achsen,
Tooltips oder Zoom; das geht mit ein paar Zeilen CSS. Recharts hätte rund 100 KB JavaScript gekostet, und die
Startseite liegt mit LCP 2,4 s schon knapp unter dem Budget von 2,5 s. Deshalb ist Recharts entfernt.

## Kerndaten vorladen, Kopf zuerst zeichnen (Phase 4)

Erste Messung der Startseite: CLS 0,51, LCP 3,5 s. Abschnitte, die nacheinander erscheinen, verschoben die Seite, und
die Kopfzeile wurde höher, sobald der Stand des Sammlers kam. Jetzt: Die vier Antworten für den Kopf stehen als
`preload` im HTML, die Seite erscheint erst mit ihnen, der Rest einen Frame nach dem Kopf; die Statuszeile hält ihren
Platz frei und ist auf schmalen Bildschirmen ausgeblendet. Ergebnis im Testserver: CLS 0, LCP 2,4 s, Performance 0,98.
Dabei fiel auf, dass `public/.htaccess` JavaScript nur als `application/javascript` komprimiert; neuere Apache-Versionen
liefern `.js` als `text/javascript`. Beide Typen stehen jetzt in der Liste, und der Testserver komprimiert wie die
Produktion.

## Testdaten der Oberfläche (Phase 4)

Vitest, Playwright und Lighthouse nutzen dieselben festen API-Antworten in `frontend/e2e/fixtures`. Sie sind echte
Antworten der eigenen API aus einer lokalen Datenbank mit den 13 Archivmonaten und der echten Abfahrtstafel vom
21.12.2026, 19:13 Uhr, keine erfundenen Werte (README dort).

## Zugseiten mit echtem Titel und in der Sitemap (Phase 5)

`/zug/{id}` liefert der Server mit dem Namen des Zugs im Titel und in der Beschreibung („RE 07:00 nach Augsburg Hbf“),
damit geteilte Links und Suchergebnisse sagen, um welchen Zug es geht; unbekannte IDs antworten mit 404. Die Sitemap
listet die Züge der Rangliste (genug Fahrten, in den letzten 60 Tagen gefahren). Die Antwort `/api/trains/{id}` wird
wie auf der Startseite vorgeladen.

## Textschriften vorladen (Phase 5)

Auf der Methodik-Seite verschob der Wechsel von der Ersatzschrift zu Nunito Sans den langen Text (CLS 0,18): Die
Zeilen brechen trotz `size-adjust` an anderer Stelle um. Nunito Sans 400 und 700 sowie Prompt 700 stehen jetzt als
`preload` im HTML, die Pfade liest `App\Frontend\FontPreloads` aus dem Vite-Manifest. Danach CLS 0 auf allen Seiten,
und die Startseite kam von LCP 2,4 auf 2,0 s. Prompt 500 und 600 sind entfernt; Überschriften nutzen nur noch 700.

## Methodik als eigene Seite (Phase 5)

Die Methodik fasst `docs/PLAN.md` Abschnitt 5 und die Entscheidungen hier zusammen, in der Form, wie sie gerade gelten
(Zug als Uhrzeit, Schwellen, Lücken), und nennt Zeitraum und Zahl der Fahrten aus der API. Ändert sich eine Regel,
gehört die Seite mit in denselben Commit.

## Zahlen in Nunito Sans statt JetBrains Mono (Phase 5)

Der Entwurf setzte Uhrzeiten, Prozente und kleine Labels in JetBrains Mono. Im Betrieb gefiel die Schrift nicht.
Jetzt stehen sie in der Textschrift Nunito Sans mit tabellarischen Ziffern (`tabular-nums`), sodass Zahlen trotzdem
bündig untereinanderstehen. Zwei Schriftdateien weniger; das Paket `@fontsource/jetbrains-mono` ist entfernt.

## Rohantworten 30 Tage, im ersten Cronlauf des Tages (Phase 6)

`raw_changes` sind ein Sicherheitsnetz für Fehler im Parser; was die Seiten brauchen, steht in `stops` und `trips`.
Der erste Cronlauf eines Tages löscht nach dem Neuaufbau der Statistik alle Rohantworten, die älter als
`app.collector.raw_keep_days` (30) sind. `fetch_log` bleibt ganz erhalten: rund 600 Zeilen am Tag, und die
Statusseite braucht die Abrufe.

## Statusseite statt Abschnitt in der Methodik (Phase 6)

`/status` zeigt den letzten erfolgreichen Abruf, Abrufe und Fehler je Tag der letzten 14 Tage, Lücken über 15 Minuten
ohne erfolgreiche Abfahrtstafel (der Cron läuft alle fünf Minuten, zwei Ausfälle in Folge sind also noch keine Lücke)
und wie weit das Archiv reicht. Vor dem ersten Abruf gibt es keine Lücke, der Sammler lief da noch nicht. Verlinkt aus
dem Footer, nicht aus der Hauptnavigation.

## Vorschaubild ohne Zahlen (Phase 6)

Geteilte Links zeigen `public/og-image.png` (1200 × 630) mit Name und dem Satz der Seite, ohne Zahlen: Ein statisches
Bild mit Quoten wäre nach einem Monat falsch. Erzeugt mit `make og-image` (Playwright, Schriften aus `@fontsource`),
keine Marken der Bahn oder der BRB. Zugseiten nutzen dasselbe Bild, ihr Titel nennt den Zug.

## Anschluss in Augsburg: Regeln (Phase 7)

Festgelegt am 21.12.2026: Es zählen nur Anschlüsse nach München (Hinweg) und aus München (Rückweg), nur Nahverkehr
(OpenBoards `REGIONAL_TRAIN`, `INTER_REGIONAL_TRAIN`, `CITY_TRAIN`), und ein Umstieg braucht mindestens 5 Minuten.

Vorschlag für die Zählung, vor dem Bau an echten Daten zu prüfen:

- **Hinweg:** Zug ab Schwabmünchen nach Augsburg. Geplanter Anschluss ist der erste Nahverkehrszug ab Augsburg Hbf
  Richtung München, der planmäßig mindestens 5 Minuten nach der planmäßigen Ankunft fährt. Erreicht, wenn er nicht
  ausfällt und mindestens 5 Minuten nach der tatsächlichen Ankunft tatsächlich abfährt. Sonst zählt der nächste
  erreichbare Zug; die Wartezeit ist dessen tatsächliche Abfahrt minus die geplante Abfahrt des verpassten.
- **Rückweg:** Nahverkehrszug aus München, Ankunft Augsburg Hbf. Geplanter Anschluss ist der erste Zug ab Augsburg,
  der in Schwabmünchen hält, mit derselben Regel.
- „Richtung München“ heißt: Ziel München oder München Hbf unter den Zwischenhalten; „aus München“ entsprechend die
  Herkunft. Die eigenen Züge werden in Augsburg über ihre Fahrt wiedererkannt (`journeyId`, sonst `dfid`).
- Gespeichert wird in `stops` mit der Bahnhofsnummer von Augsburg; die ID bekommt die Nummer vorangestellt, weil
  dieselbe Fahrt in beiden Bahnhöfen hält und sonst in einer Zeile landen würde.

`app:timetable:fetch-samples` kann dafür Zugarten (`--types`) und Zwischenhalte (`--via`) mitgeben.

## Augsburg Hbf: erste echte Antworten (Phase 7)

Abgefragt am 21.12.2026 um 22:51 Uhr, Augsburg und Schwabmünchen in derselben Minute:

- Augsburg Hbf ist `8000013`.
- Dieselbe Fahrt hat in beiden Bahnhöfen dieselbe `journeyId` (RE 57519, BRB 62797, RE 3292, RE 3295). Die `dfid`
  fehlt bei den meisten Zügen und wird nicht gebraucht.
- Die Züge Richtung München fahren als `ARV` (Arverio) mit den Linien RE9 (Ulm – München), RE80, RE89 und RB87; Ziel
  oder Herkunft ist „München Hbf“. Die Zwischenhalte stehen in `transport.via`, für die Richtung reichen Ziel und
  Herkunft.
- OpenBoards führt Nachtzüge (EN 50237, EN 40237) als `INTER_REGIONAL_TRAIN`. Der Sammler fragt deshalb nur
  `REGIONAL_TRAIN` und `CITY_TRAIN` ab.
- Spätabends kamen 16 Nahverkehrsabfahrten in zwei Stunden. Zur Hauptverkehrszeit würde ein Fenster von sechs Stunden
  die Grenze von 50 Zügen reißen; Augsburg wird deshalb in zwei Fenstern abgefragt (120 bis 30 Minuten zurück, 30 zurück
  bis 60 voraus). Damit sind es sechs Anfragen je Lauf statt zwei, rund 1.700 am Tag.
- Rohantworten von Augsburg werden nicht gespeichert (rund 50 KB je Antwort). `fetch_log` führt sie als
  `/departures@8000013`; die Warnung bei veraltetem Sammler schaut weiter nur auf Schwabmünchen.

## Anschluss: live gerechnet, ohne Archiv (Phase 7)

Die Umstiege werden bei jeder Anfrage aus `stops` gerechnet (letzte 60 Tage, nur Umstiege, die mindestens eine Stunde
zurückliegen), nicht vorab verdichtet: Es sind einige hundert Halte am Tag, und die Regel lässt sich so ändern, ohne
etwas neu aufzubauen. Gruppiert wird nach dem Zubringer (Abfahrtszeit in Schwabmünchen beziehungsweise Ankunft aus
München, Zugart und Linie), nicht nach der Zugerkennung aus 5.3. Gezeigt wird je Zubringer der geplante Anschluss der
jüngsten Fahrt, wie oft er geklappt hat und wie viel später man im Schnitt weiterfuhr. Ausgefallene Zubringer und Fahrten
ohne Anschluss (letzter Zug) zählen nicht in die Quote. Den Rückblick aus dem Archiv beschreibt der nächste Abschnitt.


## Keine Kachel für Singoldstrom (Phase 7)

Die Kachel für die Startseite von Singoldstrom ist am 22.12.2026 auf Wunsch gestrichen worden.

## Anschluss: Rückblick aus dem Archiv (Phase 7)

- Dieselbe Fahrt an zwei Bahnhöfen: Die Archiv-ID lautet `<train_line_ride_id>-<Start der Fahrt>-<Halt-Nummer>`.
  Ohne die Halt-Nummer ist sie an jedem Halt gleich (`ArchiveStop::ride()`); `train_line_ride_id` allein wiederholt sich
  von Tag zu Tag (341 Werte für 29.882 Zeilen in Schwabmünchen).
- `scripts/archive_export.py --hub 08000013` liest je Monat Schwabmünchen, Augsburg Hbf und München Hbf und behält von
  Augsburg nur Nahverkehr (Fernverkehrsarten ausgeschlossen, Liste im Skript), und davon nur Fahrten, die auch in
  Schwabmünchen halten, nach München fahren oder aus München kommen. Lokal geprüft nur an selbst gebauten Zeilen:
  Hugging Face ist in der Sandbox gesperrt, das lokale `bahn.duckdb` hat nur Schwabmünchen.
- Das Archiv kennt keine Herkunft. Als „aus München“ zählt eine Fahrt, die vor Augsburg in München Hbf hält (kleinere
  Halt-Nummer); `archive_stops.origin` ist dann „München Hbf“. Live zählt die Herkunft laut OpenBoards. Ob München Hbf
  im Archiv vollständig ist, zeigt erst der Probelauf des Workflows (`dry_run`, Zählung je Monat im Log).
- Archiv oder Sammler: Maßgeblich ist die geplante Ankunft in Augsburg. Vor dem ersten Halt, den der Sammler in Augsburg
  gesehen hat, rechnet `ConnectionStats` mit dem Archiv, danach mit den Live-Daten. Beide Quellen werden getrennt
  ausgewertet, weil ihre IDs nicht zusammenpassen; so zählt kein Umstieg doppelt. Ausfälle des Sammlers füllt das Archiv
  bei den Umstiegen nicht.
- Zeilen von Augsburg lösen beim Import keinen Neuaufbau von Fahrten und Statistik aus; `/api/status` zeigt die
  Reichweite des Archivs weiter nur für Schwabmünchen.
- Bis der Dezember im Archiv ist (Import am 5. Januar), fehlen die Tage vom 1. bis 20.12.2026.
- Probelauf am 22.12.2026 (11/2025 bis 11/2026): je Monat 5.553 bis 6.188 Zeilen, davon rund 1.600 bis 1.900 aus und
  1.700 bis 1.900 nach München, also gut 60 am Tag je Richtung. München Hbf ist im Archiv also vorhanden. Ab 12/2025
  heißt der Typ der Züge Richtung München „ARV“ statt „RE“. Danach ausgeschlossen: Busse (bis 55 Zeilen im Monat,
  Ersatzverkehr; live fragt der Sammler keine Busse ab), Sonderzüge „UEX“ und „DZ“ (bis 4). Zeilen ohne Zugart (bis 137
  im Monat) und Einzelfälle mit Zahl oder Linie als Zugart („2861“, „RE89“) bleiben drin.
- Erster echter Import am 22.12.2026: Der Probelauf hatte ohne `dry_run` schon bis Juli 2026 importiert, darunter
  79 Zeilen von Bussen und Sonderzügen. Beide Läufe brachen bei `archive-hub-2026-07-4.json` ab, das nur Zeilen ohne
  geplante Zeit enthielt (Antwort 422). Seitdem lässt der Export solche Zeilen weg, und das Senden läuft nach einer
  abgelehnten Datei weiter.

## Zweiter Umstieg: Buchloe (Phase 7)

- Auf Wunsch am 22.12.2026: Umstieg in Buchloe (`8000057`) nach und aus München, mit denselben Regeln wie Augsburg,
  wählbar auf `/anschluss`, mit Rückblick aus dem Archiv.
- `app.hubs` ist eine Liste; Sammler, Import und Auswertung laufen über alle Einträge. Als Zubringer zählt jetzt jeder
  Zug aus Schwabmünchen, der danach am Umstiegsbahnhof hält (vorher: Ziel Augsburg Hbf). Für Augsburg ergibt das
  dieselben Züge, für Buchloe die Züge Richtung Süden.
- Echte Antworten vom 22.12.2026, 05:29 bis 07:30 Uhr: 28 Abfahrten und 25 Ankünfte, alle `REGIONAL_TRAIN`. Ziele
  Richtung München heißen „München Hbf“ oder „München Hbf Gl.27-36“, beide beginnen mit „München“. Bei rund 14 Zügen
  je Stunde wären drei Stunden in einem Fenster knapp unter der Grenze von 50; Buchloe wird deshalb wie Augsburg in
  zwei Fenstern abgefragt. Je Cronlauf sind es damit zehn Anfragen statt sechs, rund 2.900 am Tag.
- `/api/connections` liefert je Umstiegsbahnhof `key`, `name`, `liveSince` (Tag des ersten eigenen Halts) und
  `directions`. Die Seite heißt „Umstieg nach München“.

## Keine weiteren Bahnhöfe (Phase 7)

Weitere Bahnhöfe nach dem Muster „Singoldstrom für jeden Ort“ sind am 22.12.2026 auf Wunsch gestrichen worden.

## PWA (Phase 7)

- Auf Wunsch am 22.12.2026: installierbar und offline lesbar, ohne Push. Übernommen aus Singoldstrom: `public/sw.js`,
  `public/manifest.webmanifest`, `frontend/src/lib/serviceWorker.ts` samt Test, die Vorbereitung in `public/.htaccess`.
- Service Worker: Seiten und `/api/*` erst Netz, offline die zuletzt geladene Fassung; `/build/*` erst Cache. Anders als
  in Singoldstrom liegt auch `/favicon.svg` im Cache, sonst meldet der Browser offline einen Fehler. `/api/internal/*`
  läuft am Service Worker vorbei.
- Ohne Netz zeigt die Seite unter dem Kopf „Keine Verbindung. Angezeigt wird der zuletzt geladene Stand.“
  (`OfflineNote`), weil der Stand im Kopf erst ab mittlerer Breite sichtbar ist.
- Icons aus `public/favicon.svg` mit `make icons` (`frontend/scripts/icons.mjs`): 192 und 512 mit Rundung, maskable 512
  und Apple-Touch 180 randlos mit Sicherheitszone.
- Datenschutzerklärung um den Cache des Service Workers ergänzt (Wortlaut wie Singoldstrom).

## OpenBoards: Nutzungsbedingungen statt Lizenz

Laut DB API Marketplace (Stand 22.12.2026) hat OpenBoards keine eigene Lizenz. Es gelten die Nutzungsbedingungen der
Web-Bahnhofstafel der DB InfraGO (http://www.bahnhof.de/bahnhof-de/nutzungsbedingungen_wbt.html); der Abschnitt „Lizenz“
regelt nur die Namensnennung bei Aufnahme in OpenStreetMap. Die DB InfraGO übernimmt keine Gewähr für Vollständigkeit
und Richtigkeit. Entscheidung des Betreibers: Die Daten gelten als Open Data, wie zuvor die Timetables-API (CC BY 4.0).
Footer und Methodik nennen die DB InfraGO, OpenBoards, „Open Data“ und die Nutzungsbedingungen, keine CC-Lizenz.
Geändert am 22.12.2026: „Open Data“ ist nicht bestätigt. Footer und Methodik schreiben deshalb „Quelle: DB InfraGO AG,
OpenBoards“; die Methodik nennt weiter die Nutzungsbedingungen.
Abschnitt IV der Bedingungen (andere Nutzung nur mit schriftlicher Zustimmung, keine übermäßige Last) ist bekannt und
bewusst so entschieden.

## Rückblick aufs Jahr (Phase 7)

- Auf Wunsch am 22.12.2026: Seite `/rueckblick/{jahr}` mit `/api/review/{jahr}`, zuerst für 2026.
- Gezählt aus `trips` gefiltert auf das Kalenderjahr (`YearTrips`), nicht aus `train_stats`: Die Tabelle deckt den ganzen
  Zeitraum ab (ab 11/2025) und lässt sich nicht nach Jahr schneiden.
- **Freigabe aus den Daten, nicht nach Datum:** Der Rückblick erscheint, wenn das Jahr in Ortszeit vorbei ist und für den
  Dezember Fahrten mit `source = archive` vorliegen. Der Sammler läuft erst seit dem 21.12.2026; ohne den Archiv-Dezember
  fehlten die Tage davor. Bis dahin antwortet die API mit `pending`, die Seite sagt „meist Anfang Januar“. Bekannt: Endet
  das Archiv (offener Punkt in `docs/PLAN.md`), erscheint ein späteres Jahr so nie; dann die Regel anpassen.
- Ein Jahr ohne Fahrten im Januar gilt als unbekannt (404), damit 2025 mit nur zwei Monaten keinen Rückblick bekommt.
- Schlimmster Tag: die meisten Fahrten mit Ärger, bei Gleichstand mehr Ausfälle, dann der frühere Tag. Die Zahl der Fahrten
  statt der Quote, weil Tage mit wenigen Fahrten (Teiltage) sonst vorn lägen. Eine Ursache nennt die Seite nicht.
- Züge des Jahres: nur mit mindestens `app.stats.min_trips` Fahrten im Jahr, wie die Rangliste; anders als dort zählen
  auch Züge, die nicht mehr fahren.
- Tage ganz ohne Fahrten stehen als Lücke auf der Seite. Sitemap nur mit freigegebenen Jahren.
- Der Footer verlinkt fest auf `REVIEW_YEAR` (`Footer.tsx`), nach dem nächsten Jahreswechsel hochzählen. Die Navigation im
  Footer heißt jetzt „Weitere Seiten“ statt „Rechtliches“, weil dort auch Status und Rückblick stehen.
- Fixture `review-2026.json`: echte Fahrten Januar bis November 2026, die Freigabe für die Erzeugung übergangen
  (`frontend/e2e/fixtures/README.md`).

## Puffer je Zug (Phase 7)

- Auf Wunsch am 22.12.2026: Abschnitt „Wie viel Puffer?“ auf `/zug/{id}`, Feld `buffer` in `/api/trains/{id}`
  (`DelayBuffer`), gerechnet aus `trips` über den ganzen Zeitraum der Zugseite.
- Perzentile 50, 80 und 90 der Verspätung nur über gefahrene Fahrten, Nearest Rank (der Wert ist immer eine echte
  Fahrt), zu früh zählt als 0. Ausfälle als eigene Zahl: Als „unendlich spät“ gezählt, gäbe es bei mehr als 10 %
  Ausfällen keinen 90-%-Wert.
- Unter `app.stats.min_trips` gefahrenen Fahrten keine Perzentile, nur die Klassen.
- Klassen für die Balken: pünktlich (0 bis 5 min, wie 5.1), 6 bis 10, 11 bis 15, 16 bis 30, über 30 min, ausgefallen;
  Anteil an allen Fahrten. Rot ab 16 Minuten und bei Ausfällen.
- Unterzeile „Wer in 9 von 10 Fällen pünktlich sein will, plant X Minuten Puffer ein“; unter sechs Minuten „Puffer braucht
  es kaum“.

## Alter der Abfahrten: `collectedAt` in `/api/board`

- Auf Wunsch am 23.12.2026, für SingoldStau: `generatedAt` ist der Zeitpunkt der Antwort. Steht der Sammler, während die
  API weiter antwortet, sehen Abfahrten damit frisch aus. Das neue Feld `collectedAt` sagt, wann der Sammler die
  ausgelieferten Abfahrten geholt hat. ISO 8601 in UTC wie `generatedAt`, `null`, wenn es noch keinen erfolgreichen Lauf
  gibt. Rein additiv, `generatedAt` bleibt.
- **Erfolgreich** heißt wie bei Warnmail, Watchdog und `/status`: Antwort mit HTTP 200, auch ohne Einträge. Andere
  Antworten ändern an `stops` nichts.
- **Pro Abfahrt gespeichert:** neue Spalte `stops.dep_seen_at`, gesetzt, wenn eine Abfahrtstafel (200) den Zug enthält.
  `updated_at` reicht nicht, weil im selben Lauf auch die Ankunftstafel den Zug anfasst; fällt nur die Abfahrtstafel
  aus, wäre `updated_at` frisch und die Abfahrtszeiten alt.
- **Ältester Lauf, der noch beiträgt:** `collectedAt` ist der kleinste `dep_seen_at` unter den ausgelieferten Abfahrten.
  Die Antwort ist nur so frisch wie ihr ältester Teil; nähme man den neuesten Lauf, verschwiege das Feld eine Abfahrt,
  die seitdem nicht mehr aktualisiert wurde.
- Bekannte Folge: Liefert die Bahn einen Zug im Fenster nicht mehr (z. B. gestrichen statt als Ausfall gemeldet), bleibt
  seine Zeile stehen, und `collectedAt` ist bis zu dessen Abfahrt alt, obwohl der Sammler läuft. Das ist gewollt: Diese
  Abfahrt ist tatsächlich alt.
- Ohne Abfahrten in der Antwort gilt der letzte erfolgreiche Abruf der Abfahrtstafel aus `fetch_log`
  (`CollectorHealth::lastSuccess()`).
- Übergang: Zeilen von vor der Spalte haben `dep_seen_at = NULL`. Die Migration füllt nichts nach, weil der Zeitpunkt
  nicht bekannt ist; für die Antwort zählt bei ihnen `updated_at`. Nach dem ersten Lauf nach dem Deployment tragen alle
  Abfahrten im Fenster den Wert.

## Dependabot: 7 Tage Wartezeit, Patch und Minor mergen von selbst

- Auf Wunsch am 28.12.2026. `cooldown: default-days: 7` in allen fünf Blöcken von `.github/dependabot.yml`: Eine neue
  Version wird erst sieben Tage nach ihrer Veröffentlichung vorgeschlagen. Schutz vor kompromittierten Releases, die
  meist in den ersten Tagen auffallen und zurückgezogen werden.
- `default-days` statt der `semver-*-days`, weil Docker, Docker Compose und GitHub Actions nur `default-days` kennen
  und die Frist überall gleich sein soll.
- **Sicherheits-Updates** nimmt Dependabot von der Wartezeit aus, das lässt sich nicht einstellen. Sie mergen bei Patch
  und Minor ebenfalls von selbst.
- Der Job `automerge` in `ci.yml` hängt per `needs` an Commitlint, Backend und Frontend und läuft nur für PRs von
  `dependabot[bot]`. Er merged damit erst nach grüner CI, auch ohne Branch-Schutz auf `main`. `gh pr merge --auto`
  wartet zusätzlich, falls ein Branch-Schutz weitere Bedingungen stellt; dafür muss im Repository „Allow auto-merge“
  eingeschaltet sein.
- Gemerged wird nur, wenn `dependabot/fetch-metadata` den Sprung als Patch oder Minor erkennt. Bei Gruppen zählt der
  größte Sprung. Major-Updates und Tags ohne erkennbare Version bleiben offen.
- **Kein automatisches Deployment:** Ein Merge mit dem `GITHUB_TOKEN` löst keinen weiteren Workflow aus, also weder CI
  auf `main` noch Deploy. Die Updates gehen mit dem nächsten Push von Hand oder per `workflow_dispatch` live.
