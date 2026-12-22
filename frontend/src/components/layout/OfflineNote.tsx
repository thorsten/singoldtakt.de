import { useSyncExternalStore } from 'react';

function subscribe(onChange: () => void): () => void {
  window.addEventListener('online', onChange);
  window.addEventListener('offline', onChange);
  return () => {
    window.removeEventListener('online', onChange);
    window.removeEventListener('offline', onChange);
  };
}

/** Ohne Netz liefert der Service Worker (public/sw.js) die zuletzt geladenen Daten; das sagt dieser Hinweis dazu. */
export function OfflineNote() {
  const online = useSyncExternalStore(
    subscribe,
    () => navigator.onLine,
    () => true,
  );
  if (online) {
    return null;
  }
  return (
    <p role="status" className="bg-problem px-4 py-2 text-center text-sm font-semibold text-white">
      Keine Verbindung. Angezeigt wird der zuletzt geladene Stand.
    </p>
  );
}
