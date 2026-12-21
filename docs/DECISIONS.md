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

## Zeiten in UTC statt Ortszeit (Phase 1)

Der Starter speichert Ortszeit (`DATETIME` in Europe/Berlin). Hier wird wie bei Singoldstrom in UTC gespeichert;
der Kernel setzt UTC als Standard, die Umrechnung in Ortszeit passiert erst in der API. So ist die doppelte Stunde
beim Wechsel auf die Winterzeit eindeutig. Der Parser rechnet die Ortszeiten der Schnittstelle (`JJMMTTHHMM`) beim
Einlesen um. Beim Archiv-Import (Phase 2) muss dieselbe Umrechnung gelten.

## Sollfahrplan: eine Stunde zurück bis fünf voraus (Phase 1)

Der Plan nennt vier Stunden je Lauf (Starter: −1 bis +2). Fällt der Cron länger als etwa eine Stunde aus, fehlen bei
diesem Fenster Halte ohne Änderung ganz, und Halte mit Änderung bleiben ohne Zugart und Planzeit. Mit −1 bis +5
überbrückt der Sammler Ausfälle bis rund fünf Stunden, für sieben statt vier Plan-Anfragen je Lauf (acht mit `fchg`).
Bei einem Lauf alle fünf Minuten sind das 96 Anfragen je Stunde. Einstellbar in `config/packages/singoldtakt.yaml`.
Prüfen, sobald das Abruflimit des Abos bekannt ist.

## Rohantworten nur von `fchg` (Phase 1)

Wie im Starter: Nur die Änderungsabfrage wird komprimiert in `raw_changes` gespeichert. Der Sollfahrplan lässt sich
innerhalb des Fensters der Schnittstelle erneut abrufen, die Änderungen nicht.

## Ziel und Herkunft bei Zügen, die hier enden oder beginnen (Phase 1, offener Punkt aus Abschnitt 10)

Im Archiv steht bei Zügen, die in Schwabmünchen enden, das Ziel „Schwabmünchen“; der Starter ließ es leer. Der Parser
setzt jetzt wie das Archiv den Bahnhofsnamen aus dem Attribut `station` der Antwort ein: als Ziel, wenn ein Halt eine
Ankunft mit Laufweg, aber keine Abfahrt hat; als Herkunft im umgekehrten Fall. Nur aus Plandaten (mit Laufweg),
damit eine Änderungsantwort ohne Abfahrt nie fälschlich „endet hier“ behauptet. Ob `station` in echten Antworten
so heißt, zeigt der erste Abruf.

## Warnung bei veraltetem Sammler: Mail aus der App und Watchdog in GitHub Actions (Phase 1)

Jeder Lauf prüft, ob der letzte erfolgreiche Abruf von `fchg` älter als 30 Minuten ist, und schickt dann eine
Warnmail (höchstens alle sechs Stunden, Muster von Singoldstrom). Das deckt Fehler der Schnittstelle ab
(Zugang abgelaufen, Limit, Ausfall), aber nicht den Ausfall des Cronjobs selbst: Läuft nichts, prüft auch nichts.
Dafür fragt `.github/workflows/watchdog.yml` alle 30 Minuten `/api/meta` ab und schlägt fehl, wenn der Sammler
veraltet ist; GitHub meldet fehlgeschlagene Läufe per Mail. Kein zusätzliches Secret nötig, weil `/api/meta`
öffentlich ist und nur Zeitpunkt und Status nennt. Aktiv erst mit der Repository-Variable `WATCHDOG=on`.

## Bahnhofsnummer: `08005444` aus dem Archiv, Form noch offen (Phase 1)

Die Nummer stammt aus `bahn.duckdb` (`SELECT DISTINCT eva FROM smue`). Die Timetables-Schnittstelle nutzt in ihren
Beispielen die siebenstellige Form ohne führende Null (`8005444`). Konfiguriert ist vorerst der Wert aus dem Archiv;
der erste echte Abruf (`make samples`, bzw. `bin/console app:timetable:fetch-samples var/timetables 8005444` zum
Vergleich) zeigt, welche Form die Schnittstelle annimmt.

## Parallele Läufe: keine Sperre (Phase 1)

Jede Anfrage hat 20 Sekunden Timeout, ein Lauf dauert also höchstens rund drei Minuten und damit weniger als der
Abstand der Cronjobs. Eine Sperre (symfony/lock) bringt deshalb wenig; überschneiden sich zwei Läufe doch, scheitert
höchstens das Einfügen eines neuen Halts am Primärschlüssel, und der nächste Lauf holt ihn nach.
