import { describe, expect, it } from 'vitest';
import type { HeroResponse, RankedTrain } from '../api/types';
import { fixture } from '../test/api';
import { factor, heroText, weekdayDelay } from './heroText';

/** Echte Antwort von /api/hero (e2e/fixtures): 13 Monate, Bahnhof 15,4 % */
const hero = fixture<HeroResponse>('/api/hero');

function withRate(train: RankedTrain, problemRate: number, time?: string): RankedTrain {
  return { ...train, problemRate, train: { ...train.train, time: time ?? train.train.time } };
}

describe('heroText with the real figures', () => {
  it('morning: the Siebener', () => {
    const text = heroText(hero, 'morning', 13, 15.4);
    expect(text.kicker).toBe('Guten Morgen · 5 bis 10 Uhr');
    expect(text.figure).toBe('61 %');
    expect(text.headline).toBe('Der Siebener nach Augsburg kommt. Nur selten um sieben.');
    expect(text.text).toBe(
      'Der RE um 07:00 war in 13 Monaten an sechs von zehn Tagen zu spät oder ganz weg, mittwochs an acht von zehn. Nimm den Kaffee mit, du hast Zeit.',
    );
  });

  it('midday: the best hour', () => {
    const text = heroText(hero, 'midday', 13, 15.4);
    expect(text.figure).toBe('5 %');
    expect(text.headline).toBe('Jetzt fahren. Besser wird’s heute nicht.');
    expect(text.text).toBe(
      'Zwischen 12 und 13 Uhr hatten nur 5,2 % der Fahrten Ärger, über den ganzen Tag 15,4 %. Wer kann, pendelt mittags.',
    );
  });

  it('evening: a coin toss with a safe alternative', () => {
    const text = heroText(hero, 'evening', 13, 15.4);
    expect(text.figure).toBe('50 %');
    expect(text.headline).toBe('Der Neun-Uhr-Zug nach Augsburg ist ein Münzwurf.');
    expect(text.text).toBe(
      'Der RE um 21:04 war übers Jahr bei jeder zweiten Fahrt zu spät oder ganz weg. Die BRB davor um 20:48 ist die sichere Wahl (10 %).',
    );
  });

  it('night: luck after eleven', () => {
    const text = heroText(hero, 'night', 13, 15.4);
    expect(text.figure).toBe('54 %');
    expect(text.headline).toBe('Nach elf wird’s Glückssache.');
    expect(text.text).toBe(
      'Der RE um 23:04 nach Augsburg hatte bei 54 % der Fahrten Ärger, der RE um 23:53 nach Memmingen bei 48 %. Immerhin kommen sie.',
    );
  });
});

describe('heroText falls back to neutral lines when the numbers do not carry', () => {
  const morningTrain = hero.periods.morning.train as RankedTrain;
  const eveningTrain = hero.periods.evening.train as RankedTrain;
  const [night1, night2] = hero.periods.night.trains as [RankedTrain, RankedTrain];

  it('morning below 50 %', () => {
    const calm: HeroResponse = { ...hero, periods: { ...hero.periods, morning: { ...hero.periods.morning, train: withRate(morningTrain, 30) } } };
    const text = heroText(calm, 'morning', null, null);
    expect(text.headline).toBe('Der RE um 07:00 nach Augsburg ist morgens das größte Risiko.');
    expect(text.text).toBe('Der RE um 07:00 war bisher an drei von zehn Tagen zu spät oder ganz weg, mittwochs an acht von zehn.');
  });

  it('morning late but not on the hour', () => {
    const late: HeroResponse = {
      ...hero,
      periods: { ...hero.periods, morning: { ...hero.periods.morning, train: withRate(morningTrain, 70, '07:13'), worstWeekday: null } },
    };
    const text = heroText(late, 'morning', 13, 15.4);
    expect(text.headline).toBe('Der RE um 07:13 nach Augsburg kommt. Nur selten pünktlich.');
    expect(text.text).toBe('Der RE um 07:13 war in 13 Monaten an sieben von zehn Tagen zu spät oder ganz weg. Nimm den Kaffee mit, du hast Zeit.');
  });

  it('midday not much better than the day', () => {
    const text = heroText(hero, 'midday', 13, 8);
    expect(text.headline).toBe('Um 12 Uhr läuft es am ruhigsten.');
    expect(text.text).toBe('Zwischen 12 und 13 Uhr hatten nur 5,2 % der Fahrten Ärger, über den ganzen Tag 8,0 %.');
    expect(heroText(hero, 'midday', 13, null).text).toBe('Zwischen 12 und 13 Uhr hatten nur 5,2 % der Fahrten Ärger.');
  });

  it('evening: mostly late, low, and without a safe alternative', () => {
    const periods = (train: RankedTrain, alternative: RankedTrain | null): HeroResponse => ({
      ...hero,
      periods: { ...hero.periods, evening: { ...hero.periods.evening, train, alternative } },
    });
    expect(heroText(periods(withRate(eveningTrain, 70), null), 'evening', 13, 15.4).headline).toBe(
      'Der Neun-Uhr-Zug nach Augsburg ist meistens zu spät.',
    );
    const low = heroText(periods(withRate(eveningTrain, 30, '21:30'), withRate(eveningTrain, 20, '20:48')), 'evening', 13, 15.4);
    expect(low.headline).toBe('Abends hakt es am häufigsten beim RE um 21:30 nach Augsburg.');
    expect(low.text).toBe('Der RE um 21:30 war übers Jahr bei 30 % der Fahrten zu spät oder ganz weg.');
    expect(heroText(periods(withRate(eveningTrain, 50, '21:30'), null), 'evening', 13, 15.4).headline).toBe(
      'Der RE um 21:30 nach Augsburg ist ein Münzwurf.',
    );
  });

  it('night with one train or low rates', () => {
    const one: HeroResponse = { ...hero, periods: { ...hero.periods, night: { ...hero.periods.night, trains: [night1] } } };
    expect(heroText(one, 'night', 13, 15.4).headline).toBe('Nachts hakt es am häufigsten beim RE um 23:04.');
    expect(heroText(one, 'night', 13, 15.4).text).toBe('Der RE um 23:04 nach Augsburg hatte bei 54 % der Fahrten Ärger.');

    const canceled: HeroResponse = {
      ...hero,
      periods: { ...hero.periods, night: { ...hero.periods.night, trains: [night1, { ...night2, cancelRate: 5 }] } },
    };
    expect(heroText(canceled, 'night', 13, 15.4).text).not.toContain('Immerhin');
  });

  it('every period without data', () => {
    const empty: HeroResponse = {
      ...hero,
      periods: {
        morning: { ...hero.periods.morning, train: null, worstWeekday: null },
        midday: { ...hero.periods.midday, hours: [], bestHour: null },
        evening: { ...hero.periods.evening, train: null, alternative: null },
        night: { ...hero.periods.night, trains: [] },
      },
    };
    for (const period of ['morning', 'midday', 'evening', 'night'] as const) {
      const text = heroText(empty, period, null, null);
      expect(text.figure).toBeNull();
      expect(text.text).toContain('zu wenig Fahrten');
    }
  });
});

describe('helpers', () => {
  it('weekdayDelay spans Monday to Friday', () => {
    const day = { trips: 50, problems: 10, canceled: 0, problemRate: 20, cancelRate: 0 };
    expect(weekdayDelay([{ ...day, weekday: 1, avgDelay: 8.6 }, { ...day, weekday: 3, avgDelay: 11.6 }, { ...day, weekday: 6, avgDelay: 30 }])).toBe(
      '9 bis 12 Minuten',
    );
    expect(weekdayDelay([{ ...day, weekday: 2, avgDelay: 4 }])).toBe('4 Minuten');
    expect(weekdayDelay([{ ...day, weekday: 7, avgDelay: 4 }])).toBeNull();
  });

  it('factor', () => {
    expect(factor(29.9, 9.5)).toBe('3×');
    expect(factor(14.4, 10.4)).toBe('1,4×');
    expect(factor(1, 0)).toBeNull();
  });
});
