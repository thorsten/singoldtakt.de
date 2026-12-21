import { useEffect, useState } from 'react';

export type ApiState<T> = { status: 'loading' } | { status: 'error' } | { status: 'ok'; data: T };

/** Lädt eine API-Antwort; ein neuer Pfad bricht die alte Anfrage ab. */
export function useApi<T>(path: string | null): ApiState<T> {
  const [state, setState] = useState<{ path: string | null; value: ApiState<T> }>({ path, value: { status: 'loading' } });

  useEffect(() => {
    if (path === null) {
      return undefined;
    }
    const controller = new AbortController();
    fetch(path, { signal: controller.signal, headers: { Accept: 'application/json' } })
      .then((response) => {
        if (!response.ok) {
          throw new Error(`HTTP ${response.status}`);
        }
        return response.json() as Promise<T>;
      })
      .then((data) => setState({ path, value: { status: 'ok', data } }))
      .catch((error: unknown) => {
        if (!(error instanceof DOMException && error.name === 'AbortError')) {
          setState({ path, value: { status: 'error' } });
        }
      });

    return () => controller.abort();
  }, [path]);

  // Antwort zu einem älteren Pfad zählt nicht mehr
  return state.path === path ? state.value : { status: 'loading' };
}
