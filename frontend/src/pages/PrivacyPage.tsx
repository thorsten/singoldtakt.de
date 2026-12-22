import { ProsePage } from './ProsePage';

export function PrivacyPage() {
  return (
    <ProsePage title="Datenschutz">
      <p>
        Singoldtakt kommt ohne Cookies, ohne Tracking, ohne Analyse-Werkzeuge und ohne Skripte oder Schriften von Drittanbietern
        aus. Deshalb gibt es auch keinen Cookie-Banner.
      </p>
      <h2>Verantwortlicher</h2>
      <p>
        Verantwortlich im Sinne der DSGVO ist der im <a href="/impressum">Impressum</a> genannte Betreiber.
      </p>
      <h2>Server-Logfiles</h2>
      <p>
        Beim Aufruf der Seite verarbeitet unser Hoster (ALL-INKL.COM – Neue Medien Münnich, Friedersdorf) technisch notwendige
        Daten wie IP-Adresse, Zeitpunkt, aufgerufene Adresse und Browserkennung in Server-Logfiles. Rechtsgrundlage ist Art. 6
        Abs. 1 lit. f DSGVO (sicherer und stabiler Betrieb). Die Logfiles werden nach kurzer Zeit gelöscht. Mit dem Hoster
        besteht ein Vertrag zur Auftragsverarbeitung.
      </p>
      <h2>Lokaler Speicher im Browser</h2>
      <p>
        Wenn Sie zwischen hellem und dunklem Modus umschalten, speichert Ihr Browser diese Wahl im lokalen Speicher
        (localStorage) unter dem Schlüssel <code>singoldtakt-theme</code>. Der Wert verlässt Ihr Gerät nicht und dient nur der
        Darstellung. Sie können ihn jederzeit über die Browsereinstellungen löschen.
      </p>
      <p>
        Damit sich die Seite als App installieren lässt und offline lesbar bleibt, legt ein Service Worker die Seiten, die
        Programmdateien und die zuletzt abgerufenen Zugdaten im Cache Ihres Browsers ab. Darin stehen keine Angaben über Sie,
        und nichts davon wird an uns oder Dritte übertragen. Sie können den Cache über die Browsereinstellungen löschen.
      </p>
      <h2>Zugdaten</h2>
      <p>
        Die Fahrplan- und Verspätungsdaten ruft unser Server bei der Deutschen Bahn ab und liefert sie selbst aus. Ihr Browser
        baut dafür keine Verbindung zur Deutschen Bahn auf.
      </p>
      <h2>Ihre Rechte</h2>
      <p>
        Sie haben das Recht auf Auskunft, Berichtigung, Löschung, Einschränkung der Verarbeitung, Widerspruch sowie das Recht auf
        Beschwerde bei einer Aufsichtsbehörde, in Bayern beim Bayerischen Landesamt für Datenschutzaufsicht (BayLDA).
      </p>
    </ProsePage>
  );
}
