import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { vi } from 'vitest';

/**
 * Echte API-Antworten aus e2e/fixtures (siehe README dort), je Pfad. Für einen Pfad ohne Datei antwortet der
 * Stub mit 404.
 */
const FILES: Record<string, string> = {
  '/api/hero': 'hero.json',
  '/api/ranking?limit=6': 'ranking-limit-6.json',
  '/api/ranking?limit=6&direction=augsburg': 'ranking-limit-6-direction-augsburg.json',
  '/api/ranking?limit=6&direction=sued': 'ranking-limit-6-direction-sued.json',
  '/api/compare': 'compare.json',
  '/api/station/months': 'station-months.json',
  '/api/station/hours': 'station-hours.json',
  '/api/board': 'board.json',
  '/api/meta': 'meta.json',
  '/api/trains/388': 'trains-worst.json',
  '/api/status': 'status.json',
  '/api/connections': 'connections.json',
  '/api/review/2026': 'review-2026.json',
};

export function fixture<T>(path: string): T {
  const file = FILES[path];
  if (file === undefined) {
    throw new Error(`No fixture for ${path}`);
  }
  return JSON.parse(readFileSync(join(__dirname, '..', '..', 'e2e', 'fixtures', file), 'utf8')) as T;
}

/** Ersetzt fetch; overrides gehen vor (Daten oder eine HTTP-Statuszahl) */
export function mockApi(overrides: Record<string, unknown> = {}) {
  const fetchMock = vi.fn((input: RequestInfo | URL) => {
    const path = String(input);
    const override = overrides[path];
    if (typeof override === 'number') {
      return Promise.resolve(new Response('{}', { status: override }));
    }
    const body = override ?? (FILES[path] === undefined ? undefined : fixture(path));
    if (body === undefined) {
      return Promise.resolve(new Response('{}', { status: 404 }));
    }
    return Promise.resolve(new Response(JSON.stringify(body), { status: 200, headers: { 'Content-Type': 'application/json' } }));
  });
  vi.stubGlobal('fetch', fetchMock);
  return fetchMock;
}
