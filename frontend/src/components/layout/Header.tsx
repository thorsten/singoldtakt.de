import type { MetaResponse } from '../../api/types';
import { useApi } from '../../api/useApi';
import { clock } from '../../lib/format';
import { ThemeToggle } from '../../theme/ThemeToggle';

const NAV = [
  { href: '/#heute', label: 'Heute' },
  { href: '/#rangliste', label: 'Rangliste' },
  { href: '/#vergleich', label: 'BRB gegen RE' },
  { href: '/anschluss', label: 'Anschluss' },
  { href: '/methodik', label: 'Methode' },
];

/**
 * Stand des Sammlers: letzter erfolgreicher Abruf, rot wenn veraltet. Erst ab sm sichtbar; der Platz ist schon vor
 * der Antwort reserviert, damit die Kopfzeile nicht springt.
 */
export function CollectorStatus() {
  const meta = useApi<MetaResponse>('/api/meta');
  const lastSuccess = meta.status === 'ok' ? meta.data.collector.lastSuccess : null;
  const stale = meta.status === 'ok' && meta.data.collector.stale;
  return (
    <p className="hidden items-center gap-2 font-figures tabular-nums text-xs text-hero-muted sm:flex">
      <span aria-hidden="true" className={`h-2 w-2 rounded-full ${stale ? 'bg-problem' : 'bg-[#4ade80]'} ${lastSuccess === null ? 'invisible' : ''}`} />
      {lastSuccess === null ? (
        <span className="invisible">Schwabmünchen · Stand 00:00</span>
      ) : (
        <span>
          Schwabmünchen · {stale ? 'veraltet, Stand' : 'Stand'} {clock(lastSuccess)}
        </span>
      )}
    </p>
  );
}

export function Header() {
  return (
    <header className="bg-hero pt-[env(safe-area-inset-top)] text-white">
      <div className="container-page flex flex-wrap items-center justify-between gap-x-6 gap-y-2 py-4">
        <a href="/" className="inline-flex min-h-11 items-center gap-2 font-display text-xl tracking-tight">
          <svg aria-hidden="true" width="18" height="18" viewBox="0 0 18 18" className="text-sun">
            <rect x="1" y="6" width="4" height="11" fill="currentColor" />
            <rect x="7" y="1" width="4" height="16" fill="currentColor" />
            <rect x="13" y="9" width="4" height="8" fill="currentColor" />
          </svg>
          <span>
            Singold<strong className="font-bold">Takt</strong>
          </span>
        </a>
        <nav aria-label="Abschnitte" className="order-last w-full sm:order-none sm:w-auto">
          <ul className="flex flex-wrap gap-x-6 text-sm">
            {NAV.map((item) => (
              <li key={item.href}>
                <a href={item.href} className="inline-flex min-h-11 items-center hover:underline">
                  {item.label}
                </a>
              </li>
            ))}
          </ul>
        </nav>
        <div className="flex items-center gap-4">
          <CollectorStatus />
          <ThemeToggle />
        </div>
      </div>
    </header>
  );
}
