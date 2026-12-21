import type { ReactElement } from 'react';
import { PageShell } from './components/layout/PageShell';
import { HomePage } from './pages/HomePage';
import { ImprintPage } from './pages/ImprintPage';
import { NotFoundPage } from './pages/NotFoundPage';
import { PrivacyPage } from './pages/PrivacyPage';

const ROUTES: Record<string, { title: string; render: () => ReactElement }> = {
  '/': { title: 'Singoldtakt – Pendeln ab Schwabmünchen', render: () => <HomePage /> },
  '/impressum': { title: 'Impressum – Singoldtakt', render: () => <ImprintPage /> },
  '/datenschutz': { title: 'Datenschutz – Singoldtakt', render: () => <PrivacyPage /> },
};

export function normalizePath(path: string): string {
  const trimmed = path.replace(/\/+$/, '');
  return trimmed === '' ? '/' : trimmed;
}

export function App({ path }: { path: string }) {
  const normalized = normalizePath(path);
  const route = ROUTES[normalized] ?? { title: 'Seite nicht gefunden – Singoldtakt', render: () => <NotFoundPage /> };
  document.title = route.title;

  return <PageShell>{route.render()}</PageShell>;
}
