import type { BufferClass, DelayBuffer } from '../api/types';
import { integer, percent } from '../lib/format';

export const BUFFER_LABELS: Record<BufferClass, string> = {
  punctual: 'pünktlich',
  '6-10': '6 bis 10 min',
  '11-15': '11 bis 15 min',
  '16-30': '16 bis 30 min',
  '31+': 'über 30 min',
  canceled: 'ausgefallen',
};

/** Klassen, die rot erscheinen: ab 16 Minuten und Ausfälle */
export const BUFFER_RED: ReadonlySet<BufferClass> = new Set(['16-30', '31+', 'canceled']);

/** Unter sechs Minuten gilt eine Fahrt als pünktlich (docs/PLAN.md 5.1) */
const PUNCTUAL_BELOW = 6;

function late(minutes: number): string {
  if (minutes === 0) {
    return 'pünktlich';
  }
  return `höchstens ${minutes} ${minutes === 1 ? 'Minute' : 'Minuten'} zu spät`;
}

/** Die Perzentile als "5 von 10" und was das heißt; ohne Perzentile leer */
export function bufferLines(buffer: DelayBuffer): Array<[string, string]> {
  const values = buffer.percentiles;
  if (values === null) {
    return [];
  }
  return [
    ['5 von 10', late(values.p50)],
    ['8 von 10', late(values.p80)],
    ['9 von 10', late(values.p90)],
  ];
}

/** Unterzeile: wie viel Puffer für neun von zehn Fahrten, dazu die Ausfälle */
export function bufferLead(buffer: DelayBuffer): string {
  if (buffer.percentiles === null) {
    return `Für eine Aussage fehlen Fahrten: Es braucht mindestens ${integer(buffer.minTrips)} gefahrene, bisher sind es ${integer(buffer.running)}.`;
  }
  const p90 = buffer.percentiles.p90;
  const plan =
    p90 < PUNCTUAL_BELOW
      ? 'In 9 von 10 Fällen kommt der Zug pünktlich, Puffer braucht es kaum.'
      : `Wer in 9 von 10 Fällen pünktlich sein will, plant ${p90} Minuten Puffer ein.`;
  const canceled = buffer.classes.find((entry) => entry.class === 'canceled');
  const cancelText =
    buffer.canceled === 0
      ? 'Ausgefallen ist keine Fahrt.'
      : `Dazu fielen ${percent(canceled?.rate ?? null, true)} der Fahrten ganz aus.`;
  return `${plan} ${cancelText}`;
}
