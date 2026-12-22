# Singoldtakt

Pendlerportal für den Bahnhof Schwabmünchen: Welche Züge sind verlässlich, welche nicht, auf Basis offener Daten
der Deutschen Bahn. Schwesterprojekt von Singoldstrom (`thorsten/singoldstrom.de`), das die Vorlage für Aufbau,
Tooling, CI, Hooks und Deployment ist: Was dort gelöst ist, wird übernommen und nicht neu erfunden.

Der Plan liegt in `docs/PLAN.md`. Arbeite die Phasen dort der Reihe nach ab und hake erledigte Punkte ab.
Entscheidungen und Abweichungen vom Plan stehen mit Begründung in `docs/DECISIONS.md`.
Referenz-Entwurf der Startseite: https://claude.ai/artifact/SUvhnojXS6z2hctaod2xMW

## Stack
- Backend: Symfony 8, PHP 8.5, Doctrine, MariaDB. Reine JSON-API unter `/api`.
- Frontend: React 19, TypeScript (strict), Tailwind CSS 4, Vite in `frontend/`, Build nach `public/build` (pentatrion/vite-bundle).
- Lokal: Docker Compose (`compose.yaml`, `make help` zeigt alle Befehle). App unter http://localhost:8080, Vite unter :5173, Adminer unter :8081.
- Hosting: all-inkl, **nur FTP, kein SSH**. Cronjobs bei all-inkl rufen URLs auf. Jede Arbeit, die der Cron anstößt,
  liegt deshalb in einem Service, den sowohl ein Console-Command (lokal) als auch ein Endpoint unter
  `/api/internal/cron/*` (Server) aufruft. Schwere Arbeit (Archiv-Import) läuft in GitHub Actions.

## Regeln
- Sprache in UI und Doku: Deutsch. Code, Bezeichner und Commits: Englisch.
- Commits nach **Conventional Commits**: `<type>(<scope>): <description>`, Beschreibung im Imperativ, klein geschrieben, ohne Punkt.
  - Typen: `feat`, `fix`, `docs`, `style`, `refactor`, `perf`, `test`, `build`, `ci`, `chore`, `revert`
  - Scopes: `api`, `collector`, `import`, `stats`, `frontend`, `ui`, `docker`, `deploy`, `deps`
  - Breaking Changes mit `!` und `BREAKING CHANGE:` im Body
  - Keine `Co-Authored-By`-Zeile und kein „Generated with Claude Code“ in Commits oder PR-Beschreibungen.
  - Ein Commit pro logischer Änderung. Der Hook `.githooks/commit-msg` prüft mit commitlint und `commitlint.config.mjs`, also mit denselben Regeln wie die CI. Nur die Scopes oben sind erlaubt, sonst keinen Scope angeben.
- Testabdeckung mindestens 80 %, sowohl Backend (PHPUnit 13) als auch Frontend (Vitest). Die CI bricht darunter ab.
- Lokal läuft alles, was die CI prüft, bevor es dort landet. Die Git-Hooks (`make hooks`) erzwingen das für Menschen und Agenten:
  - `commit-msg`: commitlint
  - `pre-commit`: `make precommit` (Mago lint, format, analyze, `tsc --noEmit`)
  - `pre-push`: commitlint über die neuen Commits und `make check` (zusätzlich Migrationen gegen MariaDB mit `doctrine:schema:validate`, PHPUnit und Vitest mit Coverage ≥ 80 %, Vite-Build, Playwright mit `make e2e` und das Lighthouse-Budget mit `make lighthouse`)
- Agenten führen diese Checks selbst aus: `make precommit` vor jedem Commit, `make check` und commitlint vor jedem Merge, Push oder „fertig“. Kommt ein neuer Check in `.github/workflows/ci.yml` dazu, gehört er auch in `make check`.
- Kann ein Check in der Umgebung nicht laufen (z. B. MariaDB oder Docker in einer Sandbox), ihn mit dem nächstbesten Ersatz ausführen und im Bericht ausdrücklich nennen, was nicht geprüft wurde. `--no-verify` nur in diesem Fall und nie stillschweigend.
- Im Frontend kein `any`.
- Gebaut wird ausschließlich in GitHub Actions (Composer ohne Dev-Pakete, Vite-Build). Deployment per FTP auf all-inkl aus der Action, nie manuell vom Rechner.
- Externe HTTP-Calls (DB OpenBoards, Hugging Face, Downloads) in Tests immer mocken. Fixtures der OpenBoards-Schnittstelle
  stammen aus echten, gekürzten Antworten; selbst gebaute Beispiele sind als solche gekennzeichnet.
- Keine Daten erfinden. Fehlt eine Zahl oder ein Feld, nachfragen oder als offen markieren. Die Werte in Abschnitt 6
  von `docs/PLAN.md` sind Prüfgrößen für Import und Auswertung, keine Beispieldaten für die Oberfläche.
- Jede Zahl auf der Seite ist über die Methodik nachvollziehbar. Freche Überschriften nur, wenn eine Zahl auf derselben
  Seite sie trägt; Ursachen nur behaupten, wo die Daten sie stützen. Keine Schuldzuweisung an Personen, kein Spott über Personal.
- Zugarten nennen (RE, BRB), keine Betreiberfirmen, solange nicht geprüft ist, wer fährt.
- Keine Cookies, kein Tracking, keine Drittanbieter-Skripte, keine extern geladenen Fonts.
- Keine Marken oder Logos der Bahn oder der BRB. Die Seite darf nicht wie ein offizielles Angebot wirken; Footer-Hinweis
  „kein Angebot der Bahn, der BRB oder der Stadt“.
- Interne Endpoints (`/api/internal/*`) nur mit Token; Tokenvergleich mit `hash_equals`.
- Zugangsdaten, API-Schlüssel und Tokens nur in `.env.local` und in den Secrets von GitHub. Nie auslesen, nie ausgeben,
  nie in Dateien schreiben, die ins Repository gehen.
- Quellenangaben (OpenBoards: „Quelle: DB InfraGO AG, OpenBoards“, nicht „Open Data“, das ist nicht bestätigt; Archiv
  `piebro/deutsche-bahn-data`, CC BY 4.0) immer im Footer.
- Vor Unumkehrbarem fragen: Repository veröffentlichen, auf `main` pushen, deployen, Daten löschen.
