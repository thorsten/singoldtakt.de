import type { Counts } from '../api/types';
import { ordinal, percent } from '../lib/format';

/**
 * Überschrift des Jahresrückblicks: der Anteil der Fahrten mit Ärger als "etwa jede siebte Fahrt", ohne passendes
 * Wort als Prozentzahl. Die Zahl steht groß darunter.
 */
export function reviewHeadline(total: Counts): string {
  if (total.problemRate === null) {
    return 'In diesem Jahr gibt es keine Fahrten.';
  }
  const word = total.problemRate > 0 ? ordinal(Math.round(100 / total.problemRate)) : null;
  if (word === null) {
    return `${percent(total.problemRate)} der Fahrten kamen zu spät oder gar nicht.`;
  }
  return `Etwa jede ${word} Fahrt kam zu spät oder gar nicht.`;
}

type Month = Counts & { month: string };

/** Bester und schlechtester Monat nach Problemquote; bei Gleichstand der frühere. Ohne Monat mit Fahrten null. */
export function extremeMonths(months: Month[]): { best: Month; worst: Month } | null {
  let best: Month | null = null;
  let worst: Month | null = null;
  for (const month of months) {
    if (month.problemRate === null) {
      continue;
    }
    if (best === null || month.problemRate < (best.problemRate ?? 0)) {
      best = month;
    }
    if (worst === null || month.problemRate > (worst.problemRate ?? 0)) {
      worst = month;
    }
  }
  return best === null || worst === null ? null : { best, worst };
}

const DAY = new Intl.DateTimeFormat('de-DE', { timeZone: 'UTC', day: 'numeric', month: 'long' });

function day(date: Date): string {
  return DAY.format(date);
}

/** Tage ohne Fahrten als Zeiträume: aufeinanderfolgende Tage werden zu "1. bis 31. Dezember" */
export function gapRanges(gaps: string[]): string[] {
  const ranges: Array<[Date, Date]> = [];
  for (const gap of gaps) {
    const date = new Date(`${gap}T00:00:00Z`);
    const last = ranges[ranges.length - 1];
    if (last !== undefined && date.getTime() - last[1].getTime() === 86_400_000) {
      last[1] = date;
    } else {
      ranges.push([date, date]);
    }
  }
  return ranges.map(([from, until]) => {
    if (from.getTime() === until.getTime()) {
      return day(from);
    }
    const sameMonth = from.getUTCMonth() === until.getUTCMonth();
    return `${sameMonth ? `${from.getUTCDate()}.` : day(from)} bis ${day(until)}`;
  });
}
