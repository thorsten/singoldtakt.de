# Deployment auf all-inkl

Gebaut und deployt wird ausschließlich in GitHub Actions (`.github/workflows/deploy.yml`), nie vom eigenen Rechner.
Der Workflow startet nach grüner CI auf `main` oder manuell. Aufbau wie bei Singoldstrom.

## Einmalig einrichten

1. **Document Root** der Domain `singoldtakt.de` im KAS auf das Unterverzeichnis `public/` stellen.
2. **PHP-Version** im KAS auf 8.5 stellen.
3. **MariaDB-Datenbank** im KAS anlegen.
4. **`.env.local`** per FTP ins Projektverzeichnis legen (wird vom Deploy nie überschrieben):

   ```dotenv
   APP_ENV=prod
   APP_SECRET=<32 zufällige Hex-Zeichen>
   DATABASE_URL="mysql://<user>:<passwort>@localhost:3306/<db>?serverVersion=<Version aus dem KAS>&charset=utf8mb4"
   CRON_TOKEN=<openssl rand -hex 32>
   IMPORT_TOKEN=<openssl rand -hex 32, anderer Wert>
   MAILER_DSN=smtp://<user>:<passwort>@<host>:587
   ADMIN_EMAIL=<eigene Adresse>
   ```

   Ohne `CRON_TOKEN`/`IMPORT_TOKEN` in `.env.local` lehnen die internen Endpoints jede Anfrage ab
   (die Defaults in `.env` sind leer, die lokalen Dev-Tokens stehen nur in `.env.dev`).
   Dazu die Zugangsdaten aus dem DB API Marketplace (Anwendung mit Abo für **OpenBoards**, Plan Free):

   ```dotenv
   DB_CLIENT_ID=<Client-ID der Anwendung>
   DB_API_KEY=<API-Key der Anwendung>
   ```
5. **GitHub Secrets** (Environment `production`): `FTP_SERVER`, `FTP_USERNAME`, `FTP_PASSWORD`, `IMPORT_TOKEN`
   (gleicher Wert wie in `.env.local`). Optional als Variablen: `APP_URL`, `FTP_SERVER_DIR`.
6. **Cronjob** im KAS, so oft wie möglich (Ziel: alle 5 Minuten, höchstens alle 10):
   `https://singoldtakt.de/api/internal/cron/timetable?token=<CRON_TOKEN>`
   Jeder Aufruf holt Abfahrts- und Ankunftstafel (drei Stunden zurück bis drei voraus). Lokal dasselbe mit
   `make collect`. Lücken nachholen (bis 30 Tage): `bin/console app:timetable:collect --from "JJJJ-MM-TT HH:MM"`.
7. **Archiv:** Der Workflow `.github/workflows/import-archive.yml` holt am 5. jedes Monats den Vormonat aus
   `piebro/deutsche-bahn-data` und schickt ihn an `/api/internal/import/archive` (Bearer `IMPORT_TOKEN`). Manuell
   mit „Run workflow“ und einer Liste von Monaten, z. B. `2025-11 2025-12`. Optional als Secret `HF_TOKEN`
   (Lesezugriff auf Hugging Face), ohne Token gilt die Drosselung für anonyme Zugriffe.
   Erstbefüllung vom eigenen Rechner aus `bahn.duckdb` (`make archive-export` legt beim ersten Aufruf `var/venv` mit duckdb an):
   `make archive-export`, danach jede Datei aus `var/archive/export/` per `curl` an den Endpunkt schicken oder die
   Monate über den Workflow holen. Lokal: `make archive-import` und `make history-check`.
   Der Workflow holt auch die Umstiege in Augsburg Hbf (`--hub 08000013`) und Buchloe (`--hub 08000057`). Auswahl
   „augsburg“ oder „buchloe“ exportiert nur diese,
   „Nur exportieren“ (`dry_run`) schickt nichts an die Produktion und zeigt im Log je Monat Zeilen, Züge aus und nach
   München und Zugarten.
8. **Watchdog:** Sobald der Cronjob läuft, in GitHub die Repository-Variable `WATCHDOG` auf `on` setzen. Dann prüft
   `.github/workflows/watchdog.yml` alle 30 Minuten `/api/meta` und schlägt fehl, wenn der Sammler veraltet ist.

## Ablauf eines Deploys

1. `composer install --no-dev`, Vite-Build, `.env.prod` mit `APP_BUILD_ID` (Commit-Hash).
2. FTP-Sync (inkrementell über die Sync-State-Datei der FTP-Deploy-Action).
3. `POST /api/internal/migrate` mit Bearer-Token: führt Doctrine-Migrationen aus und löscht die
   Container-Caches älterer Builds. Jeder Build bekommt über `APP_BUILD_ID` ein eigenes Cache-Verzeichnis
   (`var/cache/prod-<id>`), weil sich ohne SSH kein Cache leeren lässt.
4. Smoke-Test: Startseite, `/api/meta` und `/api/internal/migrate` ohne Token (muss 401 liefern).

## Fehlersuche

- **404 auf `/api/*` mit Apache-Fehlerseite:** `public/.htaccess` fehlt auf dem Server, der Rewrite auf
  `index.php` greift nicht.
- **Leere 500 ohne `var/log/`:** Die App stirbt vor dem Symfony-Boot. Typisch: `.env` fehlt auf dem Server,
  `APP_SECRET` in `.env.local` leer oder falsche PHP-Version.
- **Dateien mit Punkt fehlen (`.env`, `.htaccess`):** Die FTP-Deploy-Action lädt nur Dateien hoch, die laut
  `.ftp-deploy-sync-state.json` auf dem Server geändert sind. Ist diese Datei veraltet, fehlen Dateien dauerhaft.
  Abhilfe: `.ftp-deploy-sync-state.json` per FTP löschen und den Deploy neu starten (lädt dann alles hoch).
- **`Bearer ` ohne `***` im Log des Migrate-Schritts:** Secret `IMPORT_TOKEN` fehlt im Environment `production`.
