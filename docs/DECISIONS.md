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
Offen: Die Kontaktadresse ist vorerst die von Singoldstrom, bis es ein Postfach für `singoldtakt.de` gibt.

## Prüfen ohne Docker (Sandbox)

In der Arbeitsumgebung von Claude gibt es weder Docker noch MariaDB. Die Checks laufen dort mit `LOCAL=1`,
PHPUnit und `migrations-check` gegen SQLite (`DATABASE_URL=sqlite:///%kernel.project_dir%/var/data_test.db`,
`tests/bootstrap.php` lässt das zu), Playwright und Lighthouse mit dem Chromium des Systems (`CHROME_PATH`).
Gegen MariaDB prüft die CI.
