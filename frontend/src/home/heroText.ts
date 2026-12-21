import type { Counts, HeroResponse, PeriodName, RankedTrain } from '../api/types';
import { decimal, nickname, numberWord, percent, shortStation, tenths, weekdayAdverb } from '../lib/format';
import { HEADLINE } from './thresholds';

export interface HeroText {
  kicker: string;
  /** Große Zahl, schon formatiert, oder null ohne Daten */
  figure: string | null;
  headline: string;
  text: string;
}

export const PERIOD_LABELS: Record<PeriodName, string> = {
  morning: 'Morgens',
  midday: 'Mittags',
  evening: 'Abends',
  night: 'Nachts',
};

const KICKERS: Record<PeriodName, string> = {
  morning: 'Guten Morgen · 5 bis 10 Uhr',
  midday: 'Mahlzeit · 10 bis 16 Uhr',
  evening: 'Feierabend · 16 bis 22 Uhr',
  night: 'Gute Nacht · ab 22 Uhr',
};

const EMPTY = 'Für diese Tageszeit gibt es noch zu wenig Fahrten für eine Aussage.';

/**
 * Überschrift und Text des Kopfs je Tageszeit. Jede Zeile beruht auf einer Zahl aus der API; die freche Fassung
 * erscheint nur, wenn die Zahl die Schwelle in thresholds.ts erreicht, sonst eine neutrale.
 *
 * @param months Zahl der Monate des Zeitraums, null wenn unbekannt
 * @param stationRate Problemquote des ganzen Bahnhofs (für die Mittagsfassung)
 */
export function heroText(hero: HeroResponse, period: PeriodName, months: number | null, stationRate: number | null): HeroText {
  const kicker = KICKERS[period];
  const span = months === null ? 'bisher' : `in ${months} Monaten`;
  switch (period) {
    case 'morning':
      return { kicker, ...morning(hero.periods.morning.train, hero.periods.morning.worstWeekday, span) };
    case 'midday':
      return { kicker, ...midday(hero.periods.midday.bestHour, stationRate) };
    case 'evening':
      return { kicker, ...evening(hero.periods.evening.train, hero.periods.evening.alternative) };
    case 'night':
      return { kicker, ...night(hero.periods.night.trains) };
  }
}

type Body = Omit<HeroText, 'kicker'>;

function rateOf(counts: Counts): number {
  return counts.problemRate ?? 0;
}

function trainName(train: RankedTrain): string {
  return `${train.train.type} um ${train.train.time}`;
}

function morning(train: RankedTrain | null, weekday: (Counts & { weekday: number }) | null, span: string): Body {
  if (train === null) {
    return { figure: null, headline: 'Morgens noch ohne Rangliste.', text: EMPTY };
  }
  const rate = rateOf(train);
  const late = rate >= HEADLINE.morningLate;
  const name = nickname(train.train.time);
  const [hour, minute] = train.train.time.split(':').map(Number);
  const destination = shortStation(train.train.destination);
  let headline = `Der ${trainName(train)} nach ${destination} ist morgens das größte Risiko.`;
  if (late && minute === 0 && name !== null) {
    headline = `Der ${name} nach ${destination} kommt. Nur selten um ${numberWord(hour ?? 0)}.`;
  } else if (late) {
    headline = `Der ${trainName(train)} nach ${destination} kommt. Nur selten pünktlich.`;
  }
  let text = `Der ${trainName(train)} war ${span} an ${tenths(rate)} von zehn Tagen zu spät oder ganz weg`;
  if (weekday !== null && rateOf(weekday) > rate) {
    text += `, ${weekdayAdverb(weekday.weekday)} an ${tenths(rateOf(weekday))} von zehn`;
  }
  text += '.';
  if (late) {
    text += ' Nimm den Kaffee mit, du hast Zeit.';
  }

  return { figure: percent(rate), headline, text };
}

function midday(best: (Counts & { hour: number }) | null, stationRate: number | null): Body {
  if (best === null) {
    return { figure: null, headline: 'Mittags noch ohne Zahlen.', text: EMPTY };
  }
  const rate = rateOf(best);
  const calm = stationRate !== null && rate <= stationRate * HEADLINE.middayShare;
  const headline = calm ? 'Jetzt fahren. Besser wird’s heute nicht.' : `Um ${best.hour} Uhr läuft es am ruhigsten.`;
  let text = `Zwischen ${best.hour} und ${best.hour + 1} Uhr hatten nur ${percent(rate, true)} der Fahrten Ärger`;
  text += stationRate === null ? '.' : `, über den ganzen Tag ${percent(stationRate, true)}.`;
  if (calm) {
    text += ' Wer kann, pendelt mittags.';
  }

  return { figure: percent(rate), headline, text };
}

function evening(train: RankedTrain | null, alternative: RankedTrain | null): Body {
  if (train === null) {
    return { figure: null, headline: 'Abends noch ohne Rangliste.', text: EMPTY };
  }
  const rate = rateOf(train);
  const destination = shortStation(train.train.destination);
  const name = nickname(train.train.time);
  const subject = name === null ? `Der ${trainName(train)}` : `Der ${name}`;
  let headline = `Abends hakt es am häufigsten beim ${trainName(train)} nach ${destination}.`;
  if (rate >= HEADLINE.coinFrom && rate <= HEADLINE.coinUntil) {
    headline = `${subject} nach ${destination} ist ein Münzwurf.`;
  } else if (rate > HEADLINE.coinUntil) {
    headline = `${subject} nach ${destination} ist meistens zu spät.`;
  }
  const share = rate >= HEADLINE.coinFrom && rate <= HEADLINE.coinUntil ? 'jeder zweiten Fahrt' : `${percent(rate)} der Fahrten`;
  let text = `Der ${trainName(train)} war übers Jahr bei ${share} zu spät oder ganz weg.`;
  if (alternative !== null && rateOf(alternative) <= rate * HEADLINE.safeShare) {
    text += ` Die ${alternative.train.type} davor um ${alternative.train.time} ist die sichere Wahl (${percent(rateOf(alternative))}).`;
  }

  return { figure: percent(rate), headline, text };
}

function night(trains: RankedTrain[]): Body {
  const [first, second] = trains;
  if (first === undefined) {
    return { figure: null, headline: 'Nachts noch ohne Rangliste.', text: EMPTY };
  }
  const rate = rateOf(first);
  const hours = trains.map((train) => Number(train.train.time.slice(0, 2)));
  const lateHour = Math.min(...hours);
  const luck = trains.length === 2 && trains.every((train) => rateOf(train) >= HEADLINE.nightLuck) && lateHour >= 22;
  const headline = luck
    ? `Nach ${numberWord(lateHour - 12)} wird’s Glückssache.`
    : `Nachts hakt es am häufigsten beim ${trainName(first)}.`;
  let text = `Der ${trainName(first)} nach ${shortStation(first.train.destination)} hatte bei ${percent(rate)} der Fahrten Ärger`;
  if (second !== undefined) {
    text += `, der ${trainName(second)} nach ${shortStation(second.train.destination)} bei ${percent(rateOf(second))}`;
  }
  text += '.';
  if (luck && trains.every((train) => (train.cancelRate ?? 100) < HEADLINE.nightCancel)) {
    text += ' Immerhin kommen sie.';
  }

  return { figure: percent(rate), headline, text };
}

/** "werktags im Schnitt 9 bis 12 Minuten zu spät" aus Montag bis Freitag; null ohne Werte */
export function weekdayDelay(weekdays: Array<Counts & { weekday: number }>): string | null {
  const delays = weekdays
    .filter((day) => day.weekday <= 5 && day.avgDelay !== null)
    .map((day) => Math.round(day.avgDelay ?? 0));
  if (delays.length === 0) {
    return null;
  }
  const low = Math.min(...delays);
  const high = Math.max(...delays);
  return low === high ? `${low} Minuten` : `${low} bis ${high} Minuten`;
}

/** Faktor zweier Quoten für das Zahlenband: 3,1 → "3×", 1,4 → "1,4×" */
export function factor(a: number, b: number): string | null {
  if (b <= 0) {
    return null;
  }
  const value = a / b;
  return value >= 2 ? `${Math.round(value)}×` : `${decimal(value)}×`;
}
