import { render, screen, waitFor, within } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import type { StationResponse, TrainResponse } from '../api/types';
import { App } from '../App';
import { fixture, mockApi } from '../test/api';
import { MethodologyPage } from './MethodologyPage';
import { TrainPage, outcome } from './TrainPage';

describe('TrainPage with the real answer for the RE at 07:00', () => {
  it('shows the train, its rates and the last trips', async () => {
    mockApi();
    render(<TrainPage id={388} />);

    expect(await screen.findByRole('heading', { level: 1, name: 'RE 07:00 nach Augsburg' })).toBeInTheDocument();
    await waitFor(() => expect(document.title).toBe('RE 07:00 nach Augsburg Hbf – SingoldTakt'));
    expect(screen.getByText('61 %', { selector: 'span.block' })).toBeInTheDocument();
    expect(screen.getByText(/in 13 Monaten zu spät oder ganz weg/)).toBeInTheDocument();
    expect(screen.getByText('385')).toBeInTheDocument();
    expect(screen.getByText('9,3 min')).toBeInTheDocument();
    expect(screen.getByText(/Werktags im Schnitt 9 bis 12 Minuten zu spät\./)).toBeInTheDocument();
    expect(screen.getByText('November 2025: 92,9 %')).toBeInTheDocument();

    const trips = screen.getAllByRole('table')[0];
    expect(trips).toBeDefined();
    expect(within(trips as HTMLElement).getAllByRole('row')).toHaveLength(21);
    expect(screen.getByText(/Zugnummern in diesem Zeitraum: 3281/)).toBeInTheDocument();
  });

  it('shows how much buffer the train needs', async () => {
    mockApi();
    render(<TrainPage id={388} />);

    expect(await screen.findByRole('heading', { level: 2, name: 'Wie viel Puffer?' })).toBeInTheDocument();
    expect(
      screen.getByText('Wer in 9 von 10 Fällen pünktlich sein will, plant 20 Minuten Puffer ein. Dazu fielen 1,3 % der Fahrten ganz aus.'),
    ).toBeInTheDocument();
    expect(screen.getByText('Fahrten höchstens 7 Minuten zu spät')).toBeInTheDocument();
    const classes = screen.getByLabelText('Fahrten nach Verspätung');
    expect(within(classes).getByText('über 30 min')).toBeInTheDocument();
    expect(within(classes).getByText('39 %')).toBeInTheDocument();
  });

  it('asks for more trips below the minimum', async () => {
    const answer = fixture<TrainResponse>('/api/trains/388');
    mockApi({ '/api/trains/388': { ...answer, buffer: { ...answer.buffer, running: 12, percentiles: null } } });
    render(<TrainPage id={388} />);

    expect(await screen.findByText(/Für eine Aussage fehlen Fahrten/)).toBeInTheDocument();
    expect(screen.queryByText('5 von 10')).not.toBeInTheDocument();
  });

  it('shows "not found" for an unknown train', async () => {
    mockApi();
    render(<TrainPage id={1} />);
    expect(await screen.findByRole('heading', { level: 1, name: 'Seite nicht gefunden' })).toBeInTheDocument();
  });

  it('is reachable under /zug/{id}', async () => {
    mockApi();
    render(<App path="/zug/388" />);
    expect(await screen.findByRole('heading', { level: 1, name: 'RE 07:00 nach Augsburg' })).toBeInTheDocument();
  });

  it('puts the outcome of a trip into words', () => {
    const trip = fixture<TrainResponse>('/api/trains/388').recent[0] as TrainResponse['recent'][number];
    expect(outcome({ ...trip, canceled: true })).toBe('ausgefallen');
    expect(outcome({ ...trip, canceled: false, delayMin: -1 })).toBe('pünktlich');
    expect(outcome({ ...trip, canceled: false, delayMin: 7 })).toBe('+7 min');
  });
});

describe('MethodologyPage', () => {
  it('names the period and the rules', async () => {
    mockApi();
    render(<MethodologyPage />);

    expect(screen.getByRole('heading', { level: 1, name: 'Methodik' })).toBeInTheDocument();
    expect(await screen.findByText('29.564 Fahrten')).toBeInTheDocument();
    expect(screen.getByText(/vom 3\. November 2025 bis zum 30\. November 2026, also 13 Monate/)).toBeInTheDocument();
    expect(screen.getByRole('heading', { name: 'Bekannte Lücken' })).toBeInTheDocument();
  });

  it('keeps the place of the period while loading', () => {
    mockApi();
    render(<MethodologyPage />);
    expect(screen.getByText('00.000 Fahrten').closest('p')).toHaveClass('invisible');
  });

  it('works without the period', () => {
    const months = fixture<StationResponse<'month'>>('/api/station/months');
    mockApi({ '/api/station/months': { ...months, period: { from: null, until: null } } });
    render(<MethodologyPage />);
    expect(screen.getByRole('heading', { name: 'Zugteile' })).toBeInTheDocument();
  });
});
