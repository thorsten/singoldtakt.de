import type { ReactElement } from 'react';
import { PageShell } from './components/layout/PageShell';
import { ConnectionPage } from './pages/ConnectionPage';
import { HomePage } from './pages/HomePage';
import { ImprintPage } from './pages/ImprintPage';
import { MethodologyPage } from './pages/MethodologyPage';
import { NotFoundPage } from './pages/NotFoundPage';
import { PrivacyPage } from './pages/PrivacyPage';
import { ReviewPage } from './pages/ReviewPage';
import { StatusPage } from './pages/StatusPage';
import { TrainPage } from './pages/TrainPage';

interface Route {
  title: string;
  render: () => ReactElement;
}

const ROUTES: Record<string, Route> = {
  '/': { title: 'SingoldTakt – Pendeln ab Schwabmünchen', render: () => <HomePage /> },
  '/anschluss': { title: 'Umstieg nach München – SingoldTakt', render: () => <ConnectionPage /> },
  '/methodik': { title: 'Methodik – SingoldTakt', render: () => <MethodologyPage /> },
  '/impressum': { title: 'Impressum – SingoldTakt', render: () => <ImprintPage /> },
  '/datenschutz': { title: 'Datenschutz – SingoldTakt', render: () => <PrivacyPage /> },
  '/status': { title: 'Status – SingoldTakt', render: () => <StatusPage /> },
};

export function normalizePath(path: string): string {
  const trimmed = path.replace(/\/+$/, '');
  return trimmed === '' ? '/' : trimmed;
}

/**
 * Feste Seiten, /zug/{id} und /rueckblick/{jahr}; der Titel einer Zugseite kommt vom Server und wird nachgezogen,
 * sobald die Daten da sind
 */
export function resolve(path: string): Route {
  const normalized = normalizePath(path);
  const train = /^\/zug\/(\d+)$/.exec(normalized);
  if (train !== null) {
    const id = Number(train[1]);
    return { title: document.title, render: () => <TrainPage id={id} /> };
  }
  const review = /^\/rueckblick\/(\d{4})$/.exec(normalized);
  if (review !== null) {
    const year = Number(review[1]);
    return { title: `Rückblick ${year} – SingoldTakt`, render: () => <ReviewPage year={year} /> };
  }
  return ROUTES[normalized] ?? { title: 'Seite nicht gefunden – SingoldTakt', render: () => <NotFoundPage /> };
}

export function App({ path }: { path: string }) {
  const route = resolve(path);
  document.title = route.title;

  return <PageShell>{route.render()}</PageShell>;
}
