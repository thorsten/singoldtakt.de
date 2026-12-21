const LINK = 'underline underline-offset-2 hover:text-white';

export function Footer() {
  return (
    <footer className="mt-16 bg-hero pb-[env(safe-area-inset-bottom)] text-sm text-hero-muted">
      <div className="container-page space-y-4 py-12">
        <p className="font-display text-xl font-semibold text-white">Singoldtakt</p>
        <p>Ein privates Projekt aus Schwabmünchen – kein Angebot der Bahn, der BRB oder der Stadt Schwabmünchen.</p>
        <nav aria-label="Rechtliches">
          <ul className="flex flex-wrap gap-x-6 gap-y-2">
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
            <li>
              <a className={LINK} href="https://singoldstrom.de">
                Schwesterprojekt Singoldstrom
              </a>
            </li>
          </ul>
        </nav>
      </div>
    </footer>
  );
}
