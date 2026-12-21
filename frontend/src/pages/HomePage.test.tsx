import { render, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import type { BoardResponse, Departure, RankingResponse } from '../api/types';
import { status } from '../components/home/DepartureBoard';
import { northShare } from '../components/home/RankingSection';
import { fixture, mockApi } from '../test/api';
import { HomePage } from './HomePage';

describe('HomePage with the real API answers', () => {
  it('shows head, number band and sections', async () => {
    mockApi();
    render(<HomePage />);

    // The answer was taken at 19:13, so the evening is preselected
    expect(await screen.findByRole('heading', { level: 1, name: 'Der Neun-Uhr-Zug nach Augsburg ist ein Münzwurf.' })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Abends' })).toHaveAttribute('aria-pressed', 'true');

    expect(await screen.findByText('29.564')).toBeInTheDocument();
    expect(screen.getByText('aller Fahrten mit Ärger. Das ist etwa jeder siebte Zug.', { selector: 'dt' })).toBeInTheDocument();
    expect(screen.getByText('3×')).toBeInTheDocument();
    expect(screen.getByText('1,0 %')).toBeInTheDocument();

    expect(await screen.findByRole('heading', { name: 'Heute Abend ab Gleis' })).toBeInTheDocument();
    const board = await screen.findByRole('table');
    expect(within(board).getAllByRole('row')).toHaveLength(5);
    expect(within(board).getByText('19:26')).toBeInTheDocument();
    expect(within(board).getByText('+7 min')).toBeInTheDocument();
    expect(screen.getByText('Live · Stand 19:13')).toBeInTheDocument();

    expect(await screen.findByText(/Fünf der ersten sechs fahren nach Augsburg\./)).toBeInTheDocument();
    expect(screen.getByRole('heading', { name: 'Der RE bringt die Verspätung aus dem Allgäu mit.' })).toBeInTheDocument();
    expect(screen.getByText('Wer die Wahl hat, nimmt die BRB.')).toBeInTheDocument();
    expect(await screen.findByRole('heading', { name: 'Der Siebener, Tag für Tag' })).toBeInTheDocument();
    expect(screen.getByText(/Werktags ist er im Schnitt 9 bis 12 Minuten zu spät\./)).toBeInTheDocument();
    expect(screen.getByText(/Von 22 % im November 2025 auf 11 % ein Jahr später\./)).toBeInTheDocument();
    expect(screen.getByText('November 2025: 21,5 %')).toBeInTheDocument();
    expect(screen.getByText('23 Uhr: 49,9 %')).toBeInTheDocument();
    expect(screen.queryByText(/^4 Uhr/)).not.toBeInTheDocument();
  });

  it('switches the time of day and the ranking direction', async () => {
    const fetchMock = mockApi();
    const user = userEvent.setup();
    render(<HomePage />);

    await user.click(await screen.findByRole('button', { name: 'Morgens' }));
    expect(screen.getByRole('heading', { level: 1, name: 'Der Siebener nach Augsburg kommt. Nur selten um sieben.' })).toBeInTheDocument();
    expect(screen.getByText('61 %', { selector: 'p' })).toBeInTheDocument();

    await user.click(await screen.findByRole('button', { name: 'Ins Allgäu' }));
    expect(fetchMock).toHaveBeenCalledWith('/api/ranking?limit=6&direction=sued', expect.anything());
    await waitFor(() => expect(within(screen.getByRole('list', { name: 'Rangliste' })).getAllByRole('listitem')[0]).toHaveTextContent('23:53'));
    expect(screen.queryByText(/der ersten sechs/)).not.toBeInTheDocument();
  });

  it('says so when the API fails', async () => {
    mockApi({ '/api/hero': 500, '/api/board': 500, '/api/ranking?limit=6': 500, '/api/station/months': 500 });
    render(<HomePage />);

    await waitFor(() => expect(screen.getAllByRole('alert').length).toBeGreaterThanOrEqual(3));
  });

  it('shows an empty board', async () => {
    const board: BoardResponse = { ...fixture<BoardResponse>('/api/board'), departures: [] };
    mockApi({ '/api/board': board });
    render(<HomePage />);

    expect(await screen.findByText('In den nächsten drei Stunden fährt kein Zug ab.')).toBeInTheDocument();
  });
});

describe('board status', () => {
  const base = fixture<BoardResponse>('/api/board').departures[0] as Departure;

  it('reads the display', () => {
    expect(status({ ...base, canceled: true })).toEqual({ text: 'fällt aus', red: true });
    expect(status({ ...base, delayMin: 7, platformChanged: '3' })).toEqual({ text: '+7 min · Gleis 3', red: true });
    expect(status({ ...base, delayMin: 0, timeType: 'PREVIEW', platformChanged: null })).toEqual({ text: 'pünktlich', red: false });
    expect(status({ ...base, delayMin: null, timeType: 'SCHEDULE', platformChanged: null })).toEqual({ text: 'nach Plan', red: false });
    expect(status({ ...base, delayMin: 3, platformChanged: null })).toEqual({ text: '+3 min', red: false });
  });
});

describe('ranking sentence', () => {
  const ranking = fixture<RankingResponse>('/api/ranking?limit=6');

  it('counts the trains to Augsburg', () => {
    expect(northShare(ranking)).toBe('Fünf der ersten sechs fahren nach Augsburg.');
    const north = ranking.trains.filter((row) => row.train.direction === 'augsburg');
    expect(northShare({ ...ranking, trains: north.slice(0, 3) })).toBe('Alle drei fahren nach Augsburg.');
    const south = ranking.trains.filter((row) => row.train.direction === 'sued');
    expect(northShare({ ...ranking, trains: [...south, ...north.slice(0, 1)] })).toBe('Einer der ersten zwei fährt nach Augsburg.');
    expect(northShare({ ...ranking, trains: south })).toBeNull();
  });
});
