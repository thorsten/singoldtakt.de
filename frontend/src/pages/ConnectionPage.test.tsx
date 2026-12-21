import { render, screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import type { ConnectionRow, ConnectionsResponse } from '../api/types';
import { App } from '../App';
import { fixture, mockApi } from '../test/api';
import { ConnectionPage, share } from './ConnectionPage';

describe('ConnectionPage with the real evening of 21.12.2026', () => {
  it('shows the changes to München', async () => {
    mockApi();
    render(<ConnectionPage />);

    expect(await screen.findByText(/mindestens 5 Minuten nach der tatsächlichen Ankunft/)).toBeInTheDocument();
    const rows = within(screen.getByRole('table')).getAllByRole('row');
    expect(rows).toHaveLength(4);
    expect(rows[1]).toHaveTextContent('RE71 22:06');
    expect(rows[1]).toHaveTextContent('RE9 22:37');
    expect(rows[1]).toHaveTextContent('1 von 1');
    expect(rows[1]).toHaveTextContent('1,0 min');
  });

  it('switches to the way back', async () => {
    mockApi();
    const user = userEvent.setup();
    render(<ConnectionPage />);

    await user.click(await screen.findByRole('button', { name: 'Aus München' }));
    expect(screen.getByRole('columnheader', { name: 'Aus München' })).toBeInTheDocument();
    expect(screen.getAllByText('kein Zug').length).toBeGreaterThan(0);
    expect(screen.getAllByText('von München').length).toBeGreaterThan(0);
  });

  it('marks rare connections and copes without data', async () => {
    const data = fixture<ConnectionsResponse>('/api/connections');
    const row = data.directions.hin[0] as ConnectionRow;
    mockApi({
      '/api/connections': {
        ...data,
        directions: { hin: [{ ...row, reached: 1, missed: 3, reachedRate: 25, avgWait: null }], rueck: [] },
      },
    });
    const user = userEvent.setup();
    render(<ConnectionPage />);

    expect(await screen.findByText('1 von 4')).toHaveClass('text-problem');
    await user.click(screen.getByRole('button', { name: 'Aus München' }));
    expect(screen.getByText('Noch keine ausgewerteten Umstiege.')).toBeInTheDocument();
  });

  it('is reachable under /anschluss', async () => {
    mockApi();
    render(<App path="/anschluss" />);
    expect(screen.getByRole('heading', { level: 1, name: 'Anschluss in Augsburg' })).toBeInTheDocument();
    expect(document.title).toBe('Anschluss in Augsburg – Singoldtakt');
    expect(await screen.findByRole('table')).toBeInTheDocument();
  });

  it('counts only trips that could be judged', () => {
    const row = fixture<ConnectionsResponse>('/api/connections').directions.hin[0] as ConnectionRow;
    expect(share({ ...row, reached: 0, missed: 0 })).toBe('–');
  });
});
