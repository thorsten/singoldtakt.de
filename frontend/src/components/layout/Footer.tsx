const LINK = 'underline underline-offset-2 hover:text-text';

/** Jahr des verlinkten Rückblicks; nach dem nächsten Jahreswechsel hochzählen */
export const REVIEW_YEAR = 2026;

/** Fußzeile: wie gezählt wird, woher die Daten kommen, wer das macht. Quellen stehen immer hier (CLAUDE.md). */
export function Footer() {
  return (
    <footer className="mt-8 pb-[env(safe-area-inset-bottom)] text-sm text-muted">
      <div className="container-page">
        <div className="grid gap-8 border-t-2 border-hero py-10 md:grid-cols-3 dark:border-line">
          <p>
            <strong className="text-text">Wie wir zählen.</strong> Pünktlich heißt: weniger als sechs Minuten zu spät, so
            rechnet auch die Bahn. Ausgefallen ist ein Zug, wenn Ankunft oder Abfahrt gestrichen wurde. Zugteile, die
            gemeinsam fahren, zählen als eine Fahrt.{' '}
            <a className={LINK} href="/methodik">
              Mehr zur Methodik
            </a>
          </p>
          <p>
            <strong className="text-text">Woher die Daten kommen.</strong> DB InfraGO, Schnittstelle OpenBoards (Open Data,
            Nutzungsbedingungen der Web-Bahnhofstafel). Rückblick aus dem offenen Archiv{' '}
            <a className={LINK} href="https://huggingface.co/datasets/piebro/deutsche-bahn-data">
              piebro/deutsche-bahn-data
            </a>{' '}
            (Deutsche Bahn, CC BY 4.0).
          </p>
          <p>
            <strong className="text-text">Wer das macht.</strong> Ein privates Projekt aus Schwabmünchen. Kein Angebot der
            Bahn, der BRB oder der Stadt.
          </p>
        </div>
        <nav aria-label="Weitere Seiten" className="pb-10">
          <ul className="flex flex-wrap gap-x-6 gap-y-2">
            <li>
              <a className={LINK} href={`/rueckblick/${REVIEW_YEAR}`}>
                Rückblick {REVIEW_YEAR}
              </a>
            </li>
            <li>
              <a className={LINK} href="/status">
                Status
              </a>
            </li>
            <li>
              <a className={LINK} href="/impressum">
                Impressum
              </a>
            </li>
            <li>
              <a className={LINK} href="/datenschutz">
                Datenschutz
              </a>
            </li>
          </ul>
        </nav>
      </div>
    </footer>
  );
}
