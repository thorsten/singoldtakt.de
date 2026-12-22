import { render, screen, within } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import type { ReviewReady } from '../api/types';
import { App } from '../App';
import { fixture, mockApi } from '../test/api';
import { ReviewPage } from './ReviewPage';

describe('ReviewPage with the real trips of January to November 2026', () => {
  it('shows the year, the months, the worst day and the trains of the year', async () => {
    mockApi();
    render(<ReviewPage year={2026} />);

    expect(
      await screen.findByRole('heading', { level: 1, name: 'Etwa jede siebte Fahrt kam zu spät oder gar nicht.' }),
    ).toBeInTheDocument();
    expect(screen.getByText('15 %', { selector: 'span.block' })).toBeInTheDocument();
    expect(screen.getByText(/der 25\.030 Fahrten 2026 zu spät oder ganz weg/)).toBeInTheDocument();
    expect(screen.getByText(/Am besten lief der .* 2026 mit .*, am schlechtesten der Januar 2026 mit 20,8 %\./)).toBeInTheDocument();
    expect(screen.getByText('Montag, 20. Juli 2026')).toBeInTheDocument();
    expect(screen.getByText('32 von 79')).toBeInTheDocument();
    expect(screen.getByText(/6 davon fielen aus\. Kein Tag im Jahr hatte mehr\./)).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'BRB 14:12 nach Füssen' })).toHaveAttribute('href', '/zug/470');
    expect(screen.getByRole('link', { name: 'RE 07:00 nach Augsburg' })).toHaveAttribute('href', '/zug/388');
    expect(screen.getByText(/mindestens 50 Fahrten/)).toBeInTheDocument();
    expect(screen.getByText(/Ohne Daten: 1\. bis 31\. Dezember\./)).toBeInTheDocument();
    expect(screen.getByRole('heading', { level: 2, name: /RE|BRB/ })).toBeInTheDocument();
  });

  it('says when the review comes before it is ready', async () => {
    mockApi({ '/api/review/2026': { year: 2026, status: 'pending' } });
    render(<ReviewPage year={2026} />);

    expect(await screen.findByRole('heading', { level: 1, name: 'Rückblick 2026' })).toBeInTheDocument();
    expect(screen.getByText(/meist Anfang Januar/)).toBeInTheDocument();
  });

  it('shows "not found" for an unknown year', async () => {
    mockApi();
    render(<ReviewPage year={2019} />);
    expect(await screen.findByRole('heading', { level: 1, name: 'Seite nicht gefunden' })).toBeInTheDocument();
  });

  it('copes without a worst day, trains and gaps', async () => {
    const review = fixture<ReviewReady>('/api/review/2026');
    mockApi({
      '/api/review/2026': {
        ...review,
        worstDay: null,
        gaps: [],
        trains: { best: null, worst: null },
        months: review.months.map((month) => ({ ...month, problemRate: null })),
      },
    });
    render(<ReviewPage year={2026} />);

    expect(await screen.findByText(/Für jeden Tag 2026 liegen Fahrten vor\./)).toBeInTheDocument();
    expect(screen.queryByRole('heading', { name: 'Der schlimmste Tag' })).not.toBeInTheDocument();
    expect(screen.getAllByText('Kein Zug hat genug Fahrten.')).toHaveLength(2);
    expect(screen.getByText('Fahrten mit Ärger je Monat.')).toBeInTheDocument();
  });

  it('is reachable under /rueckblick/{year} and from the footer', async () => {
    mockApi();
    render(<App path="/rueckblick/2026" />);

    expect(document.title).toBe('Rückblick 2026 – SingoldTakt');
    expect(await screen.findByRole('heading', { level: 1 })).toBeInTheDocument();
    const footer = screen.getByRole('navigation', { name: 'Weitere Seiten' });
    expect(within(footer).getByRole('link', { name: 'Rückblick 2026' })).toHaveAttribute('href', '/rueckblick/2026');
  });
});
