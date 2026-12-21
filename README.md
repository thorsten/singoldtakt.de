# singoldtakt.de

Welche Züge ab Schwabmünchen sind verlässlich, welche nicht? Singoldtakt sammelt die Fahrplan- und Echtzeitdaten der
Deutschen Bahn für den Bahnhof Schwabmünchen und zeigt, wie oft ein Zug zu spät kam oder ausfiel.
Schwesterprojekt von [Singoldstrom](https://singoldstrom.de).

- Backend: Symfony 8 / PHP 8.5, MariaDB, reine JSON-API unter `/api`
- Frontend: React 19, TypeScript, Tailwind CSS 4, Vite (`frontend/`)
- Daten: DB Timetables (live) und das Archiv `piebro/deutsche-bahn-data` (Rückblick), beide CC BY 4.0

## Lokal starten

```
make hooks          # Git-Hooks aktivieren: commitlint, schnelle Checks vor dem Commit, make check vor dem Push
make up             # Docker-Umgebung: App http://localhost:8080, Vite :5173, Adminer :8081
make install        # Composer-Abhängigkeiten (npm installiert der node-Service beim Start)
make db-reset       # Dev-Datenbank anlegen und migrieren
```

Prüfen wie die CI: `make check` (Mago, Migrationen gegen MariaDB mit `doctrine:schema:validate`, PHPUnit mit Coverage ≥ 80 %, `tsc`, Vitest mit Coverage ≥ 80 %, Vite-Build, Playwright, Lighthouse-Budget).
Einzeln: `make e2e` (Playwright, Desktop und Mobil) und `make lighthouse`. Beide bauen das Frontend nach `frontend/e2e/.build` und starten dafür einen kleinen Testserver (`frontend/e2e/server.mjs`), ohne PHP und Datenbank.
Commit-Nachrichten: `make commitlint MSG=<Datei>` oder `make commitlint FROM=<sha> TO=<sha>`.
Ohne Docker, z. B. in einer Sandbox: `LOCAL=1` an `make` bzw. an `git commit`/`git push` hängen.

## Dokumentation

- [docs/PLAN.md](docs/PLAN.md) – Projektplan und Phasen
- [docs/DECISIONS.md](docs/DECISIONS.md) – getroffene Entscheidungen
- [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md) – Deployment auf all-inkl, Secrets, Cronjob
