import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import type { StatusResponse } from '../api/types';
import { fixture, mockApi } from '../test/api';
import { StatusPage, duration } from './StatusPage';

describe('StatusPage', () => {
  it('shows the real status answer', async () => {
    mockApi();
    render(<StatusPage />);

    expect(await screen.findByText('Letzter erfolgreicher Abruf Mo., 21.12. 19:13 Uhr.')).toBeInTheDocument();
    expect(screen.getAllByRole('row')).toHaveLength(15);
    expect(screen.getByText('Keine Lücke über 15 Minuten in diesem Zeitraum.')).toBeInTheDocument();
    expect(screen.getByText(/Das Archiv reicht bis zum 30\. November 2026/)).toBeInTheDocument();
  });

  it('lists gaps and says when the collector is stale', async () => {
    const status = fixture<StatusResponse>('/api/status');
    mockApi({
      '/api/status': {
        ...status,
        collector: { ...status.collector, stale: true },
        days: [{ date: '2026-12-21', requests: 10, ok: 8, failed: 2 }],
        gaps: [
          { from: '2026-12-21T18:13:00+00:00', until: null, minutes: 45 },
          { from: '2026-12-20T22:30:00+00:00', until: '2026-12-21T19:00:00+00:00', minutes: 1230 },
        ],
        archiveUntil: null,
        period: { from: null, until: null },
      },
    });
    render(<StatusPage />);

    expect(await screen.findByText(/^Veraltet: Letzter erfolgreicher Abruf/)).toBeInTheDocument();
    expect(screen.getByText('Mo., 21.12. 19:13 bis jetzt (45 min)')).toBeInTheDocument();
    expect(screen.getByText('So., 20.12. 23:30 bis Mo., 21.12. 20:00 (20 h 30 min)')).toBeInTheDocument();
    expect(screen.getByText('Noch keine Daten aus dem Archiv.')).toBeInTheDocument();
    expect(screen.getByText('2')).toHaveClass('text-problem');
  });

  it('before the first fetch', async () => {
    const status = fixture<StatusResponse>('/api/status');
    mockApi({ '/api/status': { ...status, collector: { ...status.collector, lastSuccess: null } } });
    render(<StatusPage />);
    expect(await screen.findByText('Der Sammler hat noch keine Abfahrtstafel abgerufen.')).toBeInTheDocument();
  });

  it('formats durations', () => {
    expect(duration(35)).toBe('35 min');
    expect(duration(120)).toBe('2 h');
    expect(duration(1230)).toBe('20 h 30 min');
  });
});
