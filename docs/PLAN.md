# SingoldTakt – Projektplan

Pendlerportal für den Bahnhof Schwabmünchen: Welche Züge sind verlässlich, welche nicht, und wann
lohnt es sich, einen früheren zu nehmen? Schwesterprojekt von Singoldstrom.

Domain: `singoldtakt.de` (bei all-inkl bestellt am 21.12.2026)
Referenz-Entwurf: https://claude.ai/artifact/SUvhnojXS6z2hctaod2xMW

---

## 1. Ziele

- **Abfahrtstafel mit Gedächtnis:** nächste Abfahrten mit Live-Status, daneben die Quote, wie oft
  derselbe Zug in der Vergangenheit zu spät oder ausgefallen war. Das ist der Teil, den der
  DB Navigator nicht zeigt.
- **Rangliste der Unzuverlässigen:** die Züge mit dem höchsten Anteil an Problemen, filterbar nach Richtung.
- **Kopf nach Tageszeit:** je nach Uhrzeit eine andere große Zahl und Überschrift (morgens, mittags,
  abends, nachts).
- **BRB gegen RE:** Vergleich der Zugarten je Richtung.
- **Zugdetail:** ein Zug nach Wochentag und im Monatsverlauf.
- **Verlauf:** Problemquote des Bahnhofs je Monat und je Stunde.
- **Methodik:** offen erklären, wie gezählt wird und woher die Daten kommen.

Nicht-Ziele (vorerst): Verbindungssuche, Preise, Nutzerkonten, Benachrichtigungen, andere Bahnhöfe,
Anschlussberechnung in Augsburg (siehe Phase 7).

### Tonfall

Die Seite darf frech sein, aber jede Zeile muss durch eine Zahl auf derselben Seite gedeckt sein.
Überschriften, die eine Ursache behaupten („bringt die Verspätung aus dem Allgäu mit“), nur dort,
wo die Daten das stützen (siehe 5.4). Keine Schuldzuweisung an Personen, kein Spott über Personal.

---

## 2. Stack

Wie Singoldstrom. Das Repository `thorsten/singoldstrom.de` ist die Vorlage für Aufbau, Tooling,
CI, Hooks und Deployment; was dort gelöst ist, wird übernommen und nicht neu erfunden.

| Bereich        | Wahl                                                                    |
|----------------|-------------------------------------------------------------------------|
| Backend        | Symfony 8, PHP 8.5, Doctrine ORM, reine JSON-API unter `/api`           |
| Datenbank      | MariaDB                                                                 |
| Frontend       | React 19, TypeScript (strict), Tailwind CSS 4, Vite in `frontend/`      |
| Integration    | `pentatrion/vite-bundle`                                                |
| Charts         | reines CSS (Recharts entfernt, siehe `docs/DECISIONS.md`)               |
| Tests Backend  | PHPUnit 13, Mago, Abdeckung ≥ 80 %                                      |
| Tests Frontend | Vitest und Testing Library, Abdeckung ≥ 80 %, Playwright, Lighthouse    |
| Lokal          | Docker Compose, `make help` zeigt alle Befehle                          |
| Commits        | Conventional Commits, commitlint lokal und in der CI                    |
| Hosting        | all-inkl, nur FTP, kein SSH. Cronjobs rufen URLs auf.                   |
| Build, Deploy  | ausschließlich GitHub Actions, FTP-Deployment bei Push auf `main`       |

Annahmen, vor dem Start bestätigen: Repository `thorsten/singoldtakt.de`, lokal unter
`/Volumes/Daten/htdocs/singoldtakt.de`.

---

## 3. Datenquellen

### 3.1 DB Timetables (live) – abgelöst durch OpenBoards

> **Stand 21.12.2026:** Timetables nimmt keine neuen Abos mehr an und wird Mitte 2027 abgeschaltet. Der Sammler
> nutzt stattdessen **OpenBoards** (`POST /departures`, `POST /arrivals`, JSON), Spezifikation in
> `docs/OpenBoards-1.0.3.json`, Begründung und Unterschiede in `docs/DECISIONS.md`. Der folgende Text beschreibt
> den ursprünglichen Plan.


- **Zugang:** DB API Marketplace, Anwendung anlegen, Timetables im kostenlosen Plan abonnieren.
  Jede Anfrage trägt die Kopfzeilen `DB-Client-Id` und `DB-Api-Key`.
- **Abfragen:** `/plan/{evaNo}/{JJMMTT}/{HH}` (Sollfahrplan einer Stunde), `/fchg/{evaNo}`
  (alle bekannten Änderungen), `/rchg/{evaNo}` (jüngste Änderungen). Antwort ist XML.
- **Lizenz:** CC BY 4.0, Quellenangabe im Footer.
- **Eigenheiten:** Die Schnittstelle liefert nur den aktuellen Stand, keine Historie. Zeiten kommen
  als `JJMMTTHHMM` in Ortszeit. Jeder Halt hat eine ID, die in Plan und Änderungen gleich ist.
- **Zu prüfen beim ersten echten Abruf:** Basisadresse, Feldnamen im XML (`tl@c`, `tl@n`, `ar@pt`,
  `dp@pt`, `@ct`, `@cs`, `@cp`, `@ppth`), Verhalten bei leerer Stunde, Abruflimit des Plans.
  Der Starter-Code beruht hier auf Vorwissen, nicht auf einem Test gegen die echte Schnittstelle.

### 3.2 Archiv `piebro/deutsche-bahn-data` (Rückblick)

- **Ort:** Hugging Face, `monthly_processed_data/data-JJJJ-MM.parquet`. Der Ordner
  `monthly_processed_data_plan` enthält Sollfahrpläne ohne Verspätungen und wird nicht gebraucht.
- **Abdeckung:** alle Bahnhöfe erst seit 02.11.2025 (für Schwabmünchen erste Zeile am 03.11.2025, 00:20), davor nur die rund 100 größten. Für
  Schwabmünchen also ab November 2025.
- **Lizenz:** CC BY 4.0 (Deutsche Bahn).
- **Spalten (Stand 11/2026):** `station_name`, `eva`, `train_type`, `train_number`, `line_number`,
  `final_destination_station`, `delay_in_min`, `time`, `arrival_planned_time`,
  `departure_planned_time`, `arrival_change_time`, `departure_change_time`, `arrival_is_canceled`,
  `departure_is_canceled`, `is_additional_stop`, `is_replacement_train`, `train_line_ride_id`, `id`.
- **Drosselung:** ohne Anmeldung 3.000 Zugriffe in fünf Minuten. Monat für Monat laden und nur die
  nötigen Spalten lesen, oder mit Token arbeiten (Token als Secret, nie im Repository).
- **Stand der Voranalyse:** Die 13 Monate 11/2025 bis 11/2026 liegen lokal in `bahn.duckdb`
  (Tabellen `smue` und `zuege`), gefiltert auf Schwabmünchen.

### 3.3 Bahn-Vorhersage (optional)

Offenes Archiv der Uni Augsburg seit 09/2021, Download über die Mobilithek, Open Database License
mit Namensnennung. Nur nötig, falls ein Rückblick vor 11/2025 gewünscht ist. Lizenzbedingungen vor
einer Nutzung lesen. Der Autor rät, den September 2025 von Verspätungsanalysen auszuschließen.

---

## 4. Datenmodell

Ausgangspunkt ist `starter/schema.sql`. In Phase 1 als Doctrine-Entities und Migrationen umsetzen.

- **`stops`:** ein Halt je Zug und Tag, Schlüssel ist die Halt-ID der Bahn. Planwerte und
  Änderungswerte in getrennten Spalten. Beim Schreiben überschreibt ein leerer Wert nie einen vorhandenen.
- **`fetch_log`:** ein Eintrag je Abruf mit Status, damit Lücken sichtbar werden.
- **`raw_changes`:** komprimierte Rohantworten der Änderungsabfrage als Sicherheitsnetz, mit
  Aufräumregel (Phase 6).
- **`trips` (neu, Phase 3):** eine Zeile je Fahrt nach dem Zusammenfassen doppelter Zugteile, mit
  `delay_min`, `canceled`, `source` (`live` oder `archive`).
- **`train_stats` (neu, Phase 3):** verdichtete Quoten je Zug, Wochentag, Monat und Stunde, damit die
  Startseite ohne schwere Abfragen auskommt.

---

## 5. Definitionen

### 5.1 Pünktlich, Ausfall, Problem
- **Pünktlich:** weniger als sechs Minuten Verspätung, wie bei der Bahn.
- **Ausfall:** Ankunft oder Abfahrt gestrichen.
- **Problem:** ausgefallen oder mindestens sechs Minuten zu spät. Das ist die Quote, die die Seite zeigt.

### 5.2 Doppelte Zugteile
Ein Zug mit zwei Teilen erscheint im Feed zweimal. Zeilen mit gleicher Planzeit, Zugart und gleichem
Ziel sind eine Fahrt. Verspätung ist der größere Wert, ausgefallen nur, wenn alle Teile ausfallen.

### 5.3 Ein Zug über die Zeit
Ein Zug wird zuerst über die Zugnummer wiedererkannt. Wechselt die Nummer (Fahrplanwechsel), gilt
er als derselbe, wenn Zugart und Ziel gleich sind und die Abfahrt höchstens fünf Minuten abweicht.
Angezeigt wird immer die aktuelle Planzeit. In den 13 Monaten der Voranalyse blieben die Abfahrtsminuten
der auffälligen Züge stabil; ob auch die Zugnummern stabil sind, ist noch zu prüfen.

### 5.4 Was die Daten zur Ursache sagen
Richtung Augsburg hat der RE dreimal so oft ein Problem wie die BRB, Richtung Süden ist der Abstand
klein. Daraus folgt: Der größte Teil des Unterschieds kommt vom langen Anlauf aus dem Allgäu, nicht
vom Betreiber. Wer die RE betreibt, ist nicht geprüft; die Seite nennt deshalb Zugarten, keine Firmen.

---

## 6. Ergebnisse der Voranalyse (11/2025 bis 11/2026)

Diese Zahlen dienen als Plausibilitätsprüfung für Import und Auswertung. Weicht das Ergebnis deutlich
ab, zuerst die Zählweise aus Abschnitt 5 prüfen.

- **Umfang:** 29.564 Fahrten in 13 Monaten, rund 2.200 bis 2.400 je Monat.
- **Bahnhof gesamt:** im Schnitt rund 15 % Problemquote, rund 1 % Ausfälle. Bester Monat 11/2026
  mit 10,9 %, schlechtester 11/2025 mit 21,5 %.
- **Zugarten:** nach Augsburg BRB 9,5 %, RE 29,9 %. Nach Süden BRB 10,4 %, RE 14,4 %.
- **Rangliste (Problemquote):** 07:00 RE Augsburg 61,3 %; 23:04 RE Augsburg 53,9 %; 21:04 RE Augsburg
  50,0 %; 23:53 RE Memmingen 46,6 %; 07:37 BRB Augsburg 39,7 %; 09:30 RE Augsburg 39,0 %;
  06:28 RE Augsburg 36,4 %; 21:53 RE Memmingen 34,7 %.
- **07:00 nach Wochentag:** Mo 61,4 %, Di 72,7 %, Mi 79,6 %, Do 67,3 %, Fr 66,7 %, Sa 40,0 %, So 41,8 %.
- **Nach Stunde:** bisher nur für 11/2026 und vor dem Zusammenfassen der Zugteile ausgewertet
  (Spitzen um 7, 21 und 23 Uhr, mittags 1 bis 3 %). Für das ganze Jahr neu rechnen.

---

## 7. Seiten

- **`/` Startseite:** Aufbau wie im Referenz-Entwurf: Kopf nach Tageszeit, Zahlenband, „Heute Abend
  ab Gleis“, Rangliste, BRB gegen RE, Zugdetail des schlechtesten Zugs, Monatsverlauf, Tagesverlauf, Footer.
- **`/zug/{id}`:** ein Zug im Detail: Quote gesamt, nach Wochentag, nach Monat, letzte Fahrten.
- **`/methodik`:** Definitionen aus Abschnitt 5, Datenquellen, Zeitraum, bekannte Lücken.
- **`/impressum`, `/datenschutz`:** wie bei Singoldstrom.

Design: Farben und Schriften aus den Tokens von Singoldstrom (Dunkelblau `#1B2A5E` als Kopffläche,
Hellgrün `#ABC950` als Akzent, Rot `#C93A32` für Problemwerte, Seitenhintergrund `#F4F6FA`), Prompt
für Überschriften, Nunito Sans für Text, eine Festbreitenschrift für Uhrzeiten und Zahlen. Schriften
selbst hosten. Hell- und Dunkelmodus wie bei Singoldstrom; der Entwurf zeigt nur die helle Fassung.
In Phase 4 als `docs/DESIGN.md` festhalten.

---

## 8. Phasen

### Phase 0: Gerüst
- [x] Repository anlegen, Gerüst aus Singoldstrom übernehmen (Symfony, Docker Compose, Makefile,
      Mago, PHPUnit, Vite, Hooks, commitlint, CI- und Deploy-Workflow), alles Fachliche entfernen
- [x] `CLAUDE.md` nach dem Vorbild von Singoldstrom, mit den Scopes dieses Projekts
- [x] `make check` läuft grün auf dem leeren Gerüst (in der Sandbox mit SQLite statt MariaDB, siehe `docs/DECISIONS.md`)
- [x] Platzhalterseite live auf `singoldtakt.de`, Deployment aus der Action

### Phase 1: Sammler (so früh wie möglich live)
- [x] ~~`TimetableParser` aus `starter/` übernehmen~~ Parser für OpenBoards (`BoardParser`), mit echten JSON-Antworten als Fixtures testen
- [x] Entities und Migrationen für `stops`, `fetch_log`, `raw_changes`
- [x] Interner Endpunkt `/api/internal/cron/timetable` mit Token (`hash_equals`); statt Plan und Änderungen
      Abfahrts- und Ankunftstafel von OpenBoards für drei Stunden zurück bis drei voraus
- [x] HTTP-Aufrufe in Tests gemockt
- [x] Cronjob im KAS, alle fünf bis zehn Minuten
- [x] Warnmail, wenn der letzte erfolgreiche Abruf älter als 30 Minuten ist
- **Meilenstein:** Nach 24 Stunden stehen alle Fahrten des Tages in `stops`, `fetch_log` zeigt
  durchgehend Status 200. Stichprobe gegen die Anzeige am Bahnhof oder im Navigator.

Hinweis: Wer nicht auf Phase 0 warten will, lädt `starter/` unverändert hoch und lässt den
Cronjob darauf laufen. Die Tabelle `stops` hat dasselbe Format und wird später übernommen.

### Phase 2: Archiv-Import
- [x] Export der 13 Monate aus `bahn.duckdb` als JSON oder CSV (Tabelle `smue`, nur nötige Spalten):
      `scripts/archive_export.py`, `make archive-export`
- [x] Import-Endpunkt `/api/internal/import/archive` mit Bearer-Token, Muster wie der Import bei Singoldstrom
- [x] GitHub Action, die monatlich den neuen Monat aus dem Archiv holt, filtert und importiert
      (DuckDB in der Action, Hugging-Face-Token als Secret): `import-archive.yml`, erster echter Lauf noch offen
- [x] Überschneidung von Archiv und Live-Daten: Live gewinnt, Archiv füllt nur Lücken
- **Meilenstein:** Zahlen aus Abschnitt 6 lassen sich aus der Datenbank reproduzieren (`make history-check`).
  Lokal mit SQLite erreicht (siehe `docs/DECISIONS.md`); auf dem Server dieselben 29.882 Zeilen importiert.

### Phase 3: Auswertung und API
- [x] Zusammenfassen doppelter Zugteile zu `trips` (5.2)
- [x] Wiedererkennen eines Zugs über die Zeit (5.3), mit Tests für Nummernwechsel und Zeitverschiebung
      (Regel angepasst: ein Zug ist eine Uhrzeit, siehe `docs/DECISIONS.md`)
- [x] Verdichtung zu `train_stats`, täglich im ersten Cronlauf nach Mitternacht
- [x] API: `/api/board` (nächste Abfahrten mit Live-Status und Quote), `/api/ranking`,
      `/api/compare` (Zugart je Richtung), `/api/trains/{id}`, `/api/station/months`,
      `/api/station/hours`
- [x] API: `/api/hero` (Zahl und Text je Tageszeit): liefert die Zahlen, die Sätze baut Phase 4
- [x] Stundenwerte für das ganze Jahr neu berechnen

### Phase 4: Startseite
- [x] `docs/DESIGN.md` aus dem Referenz-Entwurf und den Tokens von Singoldstrom
- [x] Startseite nach Abschnitt 7, alle Zahlen aus der API, keine fest verdrahteten Werte
- [x] Texte im Kopf als Vorlagen mit Schwellen: Die freche Zeile erscheint nur, wenn die Zahl sie
      trägt, sonst eine neutrale Fassung
- [x] Hell- und Dunkelmodus, Tastaturbedienung, Kontraste, Lighthouse-Budget

### Phase 5: Weitere Seiten
- [x] Zugdetail `/zug/{id}`
- [x] Methodik, Impressum, Datenschutz
- [x] Footer mit Quellen und dem Hinweis „kein Angebot der Bahn, der BRB oder der Stadt“

### Phase 6: Betrieb
- [x] Aufräumregel für `raw_changes` (z. B. älter als 30 Tage löschen)
- [x] Seite `/status` oder Abschnitt in der Methodik: letzter Abruf, Lücken im Sammler
- [x] Vorschaubild und Metadaten für geteilte Links

### Phase 7: Später
- Anschluss in Augsburg (braucht die Abfahrten in Augsburg Hbf und eine Umsteigeregel), begonnen am 21.12.2026:
  - [x] Regeln festgelegt: nur Anschlüsse nach und aus München, nur Nahverkehr, mindestens 5 Minuten Umstieg,
        Hin- und Rückweg (`docs/DECISIONS.md`)
  - [x] Echte Antworten für Augsburg Hbf: Bahnhofsnummer, `journeyId` und `dfid` gegen Schwabmünchen, Zahl der
        Nahverkehrszüge je Stunde, Ziele und Zwischenhalte Richtung München
  - [x] Zweiter Sammler für Augsburg Hbf (Abfahrten Richtung München, Ankünfte aus München, die eigenen Züge)
  - [x] Auswertung: geplanter Anschluss, erreicht oder nicht, Wartezeit bis zum nächsten Zug
  - [x] Rückblick aus dem Archiv für Augsburg Hbf (gleiche Fahrt über `train_line_ride_id`): Export mit `--hub`,
        Import, Auswertung vor dem Start des Sammlers; erster Lauf des Workflows noch offen
  - [x] API und Seite (`/api/connections`, `/anschluss`)
  - [x] Zweiter Umstieg in Buchloe, wählbar auf `/anschluss`, mit Archiv (`docs/DECISIONS.md`); erster Import offen
- PWA: installierbar und offline lesbar (`docs/DECISIONS.md`)
- Rückblick aufs Jahr, begonnen am 22.12.2026:
  - [x] `/api/review/{jahr}` und Seite `/rueckblick/{jahr}`, Freigabe nach Jahresende und Archiv-Dezember (`docs/DECISIONS.md`)
  - [ ] Rückblick 2026 nach dem Archiv-Import Anfang Januar prüfen und die Fixture neu erzeugen
- [x] Puffer je Zug auf `/zug/{id}`: Verspätung in fünf, acht und neun von zehn Fahrten (`docs/DECISIONS.md`)
- Benachrichtigung für den eigenen Zug

---

## 9. Regeln

Wie in der `CLAUDE.md` von Singoldstrom, soweit übertragbar. Besonders:

- Sprache in UI und Doku Deutsch; Code, Bezeichner und Commits Englisch.
- Conventional Commits, keine `Co-Authored-By`-Zeile, kein „Generated with Claude Code“.
- Abdeckung ≥ 80 % in Backend und Frontend; `make precommit` vor jedem Commit, `make check` vor
  jedem Push.
- Externe HTTP-Aufrufe in Tests immer mocken.
- Keine Cookies, kein Tracking, keine Drittanbieter-Skripte, keine extern geladenen Schriften.
- Keine Marken oder Logos der Bahn oder der BRB. Die Seite darf nicht wie ein offizielles Angebot wirken.
- Zugangsdaten und Tokens nur in `.env.local` und als Secrets, nie im Repository.
- Jede Zahl auf der Seite ist über die Methodik nachvollziehbar.
- Entscheidungen mit Begründung in `docs/DECISIONS.md`.

---

## 10. Offene Punkte

- ~~Feldnamen und Basisadresse der Timetables-Schnittstelle gegen die Dokumentation prüfen (3.1).~~ Ersetzt: OpenBoards
  gegen echte Antworten prüfen. Geklärt am 21.12.2026: Nummer `8005444` ohne Null, Zugarten `RE` und `BRB`.
- ~~Lizenz und Quellenangabe für OpenBoards klären.~~ Geklärt am 22.12.2026: keine eigene Lizenz, es gelten die
  Nutzungsbedingungen der Web-Bahnhofstafel; „Open Data“ ist nicht bestätigt, Quellenangabe „Quelle: DB InfraGO AG,
  OpenBoards“ (`docs/DECISIONS.md`).
- Kürzestes Cron-Intervall im KAS klären; Singoldstrom nutzt zehn Minuten.
- Stabilität der Zugnummern über das Jahr prüfen (5.3).
- ~~Liefert `/fchg` einen Halt auch noch kurz nach der Abfahrt?~~ Geklärt laut Spezifikation: OpenBoards liefert bis
  30 Tage zurück, abgefahrene Züge mit `timeType=REAL`. Mit den Rohantworten der ersten Woche bestätigen.
- ~~Züge, die in Schwabmünchen enden: Ziel einheitlich behandeln.~~ Geklärt: OpenBoards liefert das Ziel der Fahrt,
  also „Schwabmünchen“ wie im Archiv.
- Läuft das Archiv `piebro/deutsche-bahn-data` nach dem Ende von Timetables (Mitte 2027) weiter?
- Ab welchem Tag liegt die Monatsdatei auf Hugging Face? Der Workflow läuft am 5.; schlägt er fehl, später manuell starten.
- Lizenztext und Namensnennung für das Archiv im Footer final formulieren.
