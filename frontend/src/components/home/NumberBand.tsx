import type { CompareResponse, Counts } from '../../api/types';
import { factor } from '../../home/heroText';
import { HEADLINE } from '../../home/thresholds';
import { integer, ordinal, percent } from '../../lib/format';

/** Zahlenband unter dem Kopf: Problemquote, Ausfälle, RE gegen BRB nach Augsburg, Zahl der Fahrten */
export function NumberBand({ total, compare, months }: { total: Counts; compare: CompareResponse | null; months: number | null }) {
  const rate = total.problemRate;
  const shown = rate === null ? null : Math.round(rate);
  const every = shown === null || shown === 0 ? null : ordinal(Math.round(100 / shown));
  const north = compare?.directions.augsburg ?? [];
  const re = north.find((row) => row.type === 'RE')?.problemRate ?? null;
  const brb = north.find((row) => row.type === 'BRB')?.problemRate ?? null;
  const times = re === null || brb === null ? null : factor(re, brb);
  const cancel = total.cancelRate;

  const items: Array<{ figure: string; text: string }> = [
    {
      figure: percent(rate),
      text: every === null ? 'aller Fahrten mit Ärger.' : `aller Fahrten mit Ärger. Das ist etwa jeder ${every} Zug.`,
    },
    {
      figure: percent(cancel, true),
      text: cancel !== null && cancel < HEADLINE.goodCancel ? 'ausgefallen. Das ist die gute Nachricht.' : 'ausgefallen.',
    },
  ];
  if (times !== null) {
    items.push({ figure: times, text: 'so oft Ärger im RE nach Augsburg wie in der BRB.' });
  }
  items.push({
    figure: integer(total.trips),
    text: months === null ? 'Fahrten ausgewertet, jede einzelne.' : `Fahrten in ${months} Monaten ausgewertet, jede einzelne.`,
  });

  return (
    <div className="bg-sun text-hero">
      <dl className="container-page grid grid-cols-2 gap-6 py-8 lg:grid-cols-4">
        {items.map((item) => (
          <div key={item.text}>
            <dt className="sr-only">{item.text}</dt>
            <dd>
              <span className="block font-figures tabular-nums text-3xl font-bold sm:text-4xl">{item.figure}</span>
              <span className="mt-2 block text-sm" aria-hidden="true">
                {item.text}
              </span>
            </dd>
          </div>
        ))}
      </dl>
    </div>
  );
}
