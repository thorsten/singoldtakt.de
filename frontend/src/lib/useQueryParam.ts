import { useState } from 'react';

/**
 * Filter in der URL (?name=wert), damit eine Ansicht teilbar ist und ein Neuladen übersteht. Der Standardwert steht
 * nicht in der URL; unbekannte Werte fallen auf ihn zurück.
 */
export function useQueryParam<T extends string>(name: string, allowed: readonly T[], fallback: T): [T, (value: T) => void] {
  const [value, setValue] = useState<T>(() => {
    const raw = new URLSearchParams(window.location.search).get(name);
    return allowed.find((item) => item === raw) ?? fallback;
  });

  const change = (next: T): void => {
    const url = new URL(window.location.href);
    if (next === fallback) {
      url.searchParams.delete(name);
    } else {
      url.searchParams.set(name, next);
    }
    window.history.replaceState(window.history.state, '', url);
    setValue(next);
  };

  return [value, change];
}
