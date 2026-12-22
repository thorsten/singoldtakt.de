import { describe, expect, it } from 'vitest';
import type { Counts } from '../api/types';
import { extremeMonths, gapRanges, reviewHeadline } from './reviewText';

function counts(problemRate: number | null): Counts {
  return { trips: 100, problems: 0, canceled: 0, problemRate, cancelRate: 0, avgDelay: 0 };
}

describe('reviewHeadline', () => {
  it('puts the rate into "every nth trip"', () => {
    expect(reviewHeadline(counts(14.8))).toBe('Etwa jede siebte Fahrt kam zu spät oder gar nicht.');
    expect(reviewHeadline(counts(25))).toBe('Etwa jede vierte Fahrt kam zu spät oder gar nicht.');
  });

  it('falls back to the percentage without a word for the share', () => {
    expect(reviewHeadline(counts(70))).toBe('70 % der Fahrten kamen zu spät oder gar nicht.');
    expect(reviewHeadline(counts(4))).toBe('4 % der Fahrten kamen zu spät oder gar nicht.');
  });

  it('says so without trips', () => {
    expect(reviewHeadline(counts(null))).toBe('In diesem Jahr gibt es keine Fahrten.');
  });
});

describe('extremeMonths', () => {
  it('finds the best and the worst month, the earlier one on a tie', () => {
    const months = [
      { month: '2026-01', ...counts(20.8) },
      { month: '2026-02', ...counts(11.9) },
      { month: '2026-03', ...counts(11.9) },
      { month: '2026-04', ...counts(null) },
      { month: '2026-05', ...counts(20.8) },
    ];
    const extremes = extremeMonths(months);
    expect(extremes?.best.month).toBe('2026-02');
    expect(extremes?.worst.month).toBe('2026-01');
  });

  it('is null without months with trips', () => {
    expect(extremeMonths([{ month: '2026-01', ...counts(null) }])).toBeNull();
  });
});

describe('gapRanges', () => {
  it('joins consecutive days', () => {
    expect(gapRanges(['2026-03-05', '2026-12-01', '2026-12-02', '2026-12-31'])).toEqual([
      '5. März',
      '1. bis 2. Dezember',
      '31. Dezember',
    ]);
  });

  it('spans months', () => {
    expect(gapRanges(['2026-01-31', '2026-02-01'])).toEqual(['31. Januar bis 1. Februar']);
  });

  it('is empty without gaps', () => {
    expect(gapRanges([])).toEqual([]);
  });
});
