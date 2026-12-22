import { describe, expect, it } from 'vitest';
import type { DelayBuffer } from '../api/types';
import { BUFFER_LABELS, bufferLead, bufferLines } from './bufferText';

function buffer(overrides: Partial<DelayBuffer> = {}): DelayBuffer {
  return {
    running: 380,
    canceled: 5,
    minTrips: 50,
    percentiles: { p50: 7, p80: 15, p90: 20 },
    classes: [
      { class: 'punctual', trips: 149, rate: 38.7 },
      { class: 'canceled', trips: 5, rate: 1.3 },
    ],
    ...overrides,
  };
}

describe('bufferLines', () => {
  it('puts the percentiles into "n of ten trips"', () => {
    expect(bufferLines(buffer())).toEqual([
      ['5 von 10', 'höchstens 7 Minuten zu spät'],
      ['8 von 10', 'höchstens 15 Minuten zu spät'],
      ['9 von 10', 'höchstens 20 Minuten zu spät'],
    ]);
  });

  it('calls zero minutes on time and uses the singular', () => {
    expect(bufferLines(buffer({ percentiles: { p50: 0, p80: 1, p90: 6 } }))).toEqual([
      ['5 von 10', 'pünktlich'],
      ['8 von 10', 'höchstens 1 Minute zu spät'],
      ['9 von 10', 'höchstens 6 Minuten zu spät'],
    ]);
  });

  it('is empty without percentiles', () => {
    expect(bufferLines(buffer({ percentiles: null }))).toEqual([]);
  });
});

describe('bufferLead', () => {
  it('names the buffer for nine of ten trips and the cancellations', () => {
    expect(bufferLead(buffer())).toBe(
      'Wer in 9 von 10 Fällen pünktlich sein will, plant 20 Minuten Puffer ein. Dazu fielen 1,3 % der Fahrten ganz aus.',
    );
  });

  it('says so when no trip was cancelled or no buffer is needed', () => {
    expect(
      bufferLead(buffer({ canceled: 0, percentiles: { p50: 0, p80: 0, p90: 3 }, classes: [{ class: 'canceled', trips: 0, rate: 0 }] })),
    ).toBe('In 9 von 10 Fällen kommt der Zug pünktlich, Puffer braucht es kaum. Ausgefallen ist keine Fahrt.');
  });

  it('asks for more trips below the minimum', () => {
    expect(bufferLead(buffer({ running: 12, percentiles: null }))).toBe(
      'Für eine Aussage fehlen Fahrten: Es braucht mindestens 50 gefahrene, bisher sind es 12.',
    );
  });
});

describe('BUFFER_LABELS', () => {
  it('names every class', () => {
    expect(Object.keys(BUFFER_LABELS)).toEqual(['punctual', '6-10', '11-15', '16-30', '31+', 'canceled']);
  });
});
