import { describe, expect, it } from 'vitest';
import {
  clock,
  decimal,
  integer,
  monthInitial,
  monthName,
  monthsBetween,
  nickname,
  numberWord,
  ordinal,
  percent,
  shortStation,
  tenths,
  weekdayAdverb,
} from './format';

describe('format', () => {
  it('formats numbers the German way', () => {
    expect(percent(61.3)).toBe('61 %');
    expect(percent(1.04, true)).toBe('1,0 %');
    expect(percent(null)).toBe('–');
    expect(integer(29564)).toBe('29.564');
    expect(decimal(9.3)).toBe('9,3');
  });

  it('shows times in Schwabmünchen', () => {
    expect(clock('2026-12-21T18:29:00+00:00')).toBe('19:29');
    expect(clock('2026-07-01T05:00:00+00:00')).toBe('07:00');
  });

  it('puts shares into words', () => {
    expect(tenths(61.3)).toBe('sechs');
    expect(tenths(79.6)).toBe('acht');
    expect(tenths(8)).toBe('einem');
    expect(tenths(3)).toBe('keinem');
    expect(numberWord(11)).toBe('elf');
    expect(numberWord(13)).toBe('13');
    expect(ordinal(7)).toBe('siebte');
    expect(ordinal(30)).toBeNull();
    expect(weekdayAdverb(3)).toBe('mittwochs');
    expect(weekdayAdverb(9)).toBe('');
  });

  it('names months and counts them', () => {
    expect(monthName('2025-11')).toBe('November 2025');
    expect(monthInitial('2026-01')).toBe('J');
    expect(monthsBetween('2025-11-03', '2026-11-30')).toBe(13);
    expect(monthsBetween(null, '2026-11-30')).toBeNull();
  });

  it('shortens station names', () => {
    expect(shortStation('Augsburg Hbf')).toBe('Augsburg');
    expect(shortStation('Kempten(Allgäu)Hbf')).toBe('Kempten');
    expect(shortStation('Memmingen')).toBe('Memmingen');
    expect(shortStation(null)).toBe('?');
  });

  it('gives trains a nickname by their time', () => {
    expect(nickname('07:00')).toBe('Siebener');
    expect(nickname('06:00')).toBe('Sechser');
    expect(nickname('23:00')).toBe('Elfer');
    expect(nickname('21:04')).toBe('Neun-Uhr-Zug');
    expect(nickname('13:05')).toBe('Ein-Uhr-Zug');
    expect(nickname('12:00')).toBe('Zwölfer');
    expect(nickname('23:53')).toBeNull();
    expect(nickname('kaputt')).toBeNull();
  });
});
