/** Zahlen, Zeiten und Wörter für die Seite. Zeiten immer in Ortszeit Schwabmünchen. */

const ZONE = 'Europe/Berlin';

const INTEGER = new Intl.NumberFormat('de-DE', { maximumFractionDigits: 0 });
const ONE_DECIMAL = new Intl.NumberFormat('de-DE', { minimumFractionDigits: 1, maximumFractionDigits: 1 });

/** 61,3 → "61 %"; mit decimals: "61,3 %". Ohne Wert ein Gedankenstrich. */
export function percent(value: number | null | undefined, decimals = false): string {
  if (value === null || value === undefined) {
    return '–';
  }
  return `${(decimals ? ONE_DECIMAL : INTEGER).format(value)} %`;
}

export function integer(value: number): string {
  return INTEGER.format(value);
}

export function decimal(value: number): string {
  return ONE_DECIMAL.format(value);
}

/** ISO-Zeitpunkt → "19:29" in Ortszeit */
export function clock(iso: string): string {
  return new Intl.DateTimeFormat('de-DE', { timeZone: ZONE, hour: '2-digit', minute: '2-digit' }).format(new Date(iso));
}

const NUMBER_WORDS = ['null', 'eins', 'zwei', 'drei', 'vier', 'fünf', 'sechs', 'sieben', 'acht', 'neun', 'zehn', 'elf', 'zwölf'];

/** 7 → "sieben", 1 → "eins"; über zwölf als Ziffern */
export function numberWord(value: number): string {
  return NUMBER_WORDS[value] ?? String(value);
}

/** Anteil als "x von zehn": 61,3 → "sechs", 8 → "einem", 2 → "keinem" */
export function tenths(rate: number): string {
  const count = Math.round(rate / 10);
  if (count === 0) {
    return 'keinem';
  }
  return count === 1 ? 'einem' : numberWord(count);
}

const ORDINALS: Record<number, string> = {
  2: 'zweite',
  3: 'dritte',
  4: 'vierte',
  5: 'fünfte',
  6: 'sechste',
  7: 'siebte',
  8: 'achte',
  9: 'neunte',
  10: 'zehnte',
  11: 'elfte',
  12: 'zwölfte',
};

/** 7 → "siebte"; ohne Wort null */
export function ordinal(value: number): string | null {
  return ORDINALS[value] ?? null;
}

export const WEEKDAYS = ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'];
const WEEKDAY_ADVERBS = ['montags', 'dienstags', 'mittwochs', 'donnerstags', 'freitags', 'samstags', 'sonntags'];

/** 3 → "mittwochs" (1 = Montag) */
export function weekdayAdverb(weekday: number): string {
  return WEEKDAY_ADVERBS[weekday - 1] ?? '';
}

const MONTHS = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];

/** "2025-11" → "November 2025" */
export function monthName(month: string): string {
  const [year, number] = month.split('-').map(Number);
  return `${MONTHS[(number ?? 1) - 1] ?? ''} ${year ?? ''}`.trim();
}

/** "2025-11" → "N" */
export function monthInitial(month: string): string {
  return monthName(month).charAt(0);
}

/** Zahl der Kalendermonate zwischen zwei Tagen, beide eingeschlossen: 2025-11-03 bis 2026-11-30 → 13 */
export function monthsBetween(from: string | null, until: string | null): number | null {
  if (from === null || until === null) {
    return null;
  }
  const [fy, fm] = from.split('-').map(Number);
  const [uy, um] = until.split('-').map(Number);
  return ((uy ?? 0) - (fy ?? 0)) * 12 + ((um ?? 0) - (fm ?? 0)) + 1;
}

/** "Augsburg Hbf" → "Augsburg", "Kempten(Allgäu)Hbf" → "Kempten" */
export function shortStation(name: string | null): string {
  if (name === null) {
    return '?';
  }
  return name.replace(/\(.*?\)/g, '').replace(/\s*Hbf$/, '').trim();
}

/**
 * Spitzname eines Zugs nach seiner Abfahrt: zur vollen Stunde "der Siebener", bis zehn nach "der Neun-Uhr-Zug"
 * (Stunde im Zwölf-Stunden-Takt), sonst keiner.
 */
export function nickname(time: string): string | null {
  const [hour, minute] = time.split(':').map(Number);
  if (hour === undefined || minute === undefined || Number.isNaN(hour) || Number.isNaN(minute)) {
    return null;
  }
  const twelve = hour % 12 === 0 ? 12 : hour % 12;
  const word = numberWord(twelve);
  const capital = word.charAt(0).toUpperCase() + word.slice(1);
  if (minute === 0) {
    // sieben → Siebener, sechs → Sechser, elf → Elfer
    return `${capital.replace(/en$/, '')}${capital.endsWith('en') ? 'ener' : 'er'}`;
  }
  return minute < 10 ? `${twelve === 1 ? 'Ein' : capital}-Uhr-Zug` : null;
}
