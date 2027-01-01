import type { Direction, RankingResponse } from '../../api/types';
import { type ApiState, useApi } from '../../api/useApi';
import { RED } from '../../home/thresholds';
import { numberWord, percent } from '../../lib/format';
import { useQueryParam } from '../../lib/useQueryParam';
import { Bar } from './Bars';
import { Pending, ROW_LINK, Section } from './Section';

type Filter = Direction | 'alle';

const FILTERS: Array<{ value: Filter; label: string }> = [
  { value: 'alle', label: 'Alle' },
  { value: 'augsburg', label: 'Nach Augsburg' },
  { value: 'sued', label: 'Ins Allgäu' },
];

export const RANKING_LIMIT = 6;

/** "Fünf der ersten sechs fahren nach Augsburg." – nur in der ungefilterten Liste */
export function northShare(ranking: RankingResponse): string | null {
  const count = ranking.trains.filter((row) => row.train.direction === 'augsburg').length;
  const total = ranking.trains.length;
  if (total < 2 || count === 0) {
    return null;
  }
  const word = numberWord(count);
  const capital = word.charAt(0).toUpperCase() + word.slice(1);
  const subject = count === total ? `Alle ${word === 'eins' ? 'ein' : word}` : `${capital === 'Eins' ? 'Einer' : capital} der ersten ${numberWord(total)}`;
  return `${subject} ${count === 1 ? 'fährt' : 'fahren'} nach Augsburg.`;
}

/** Die ungefilterte Liste lädt die Startseite schon (all), die Richtungen erst auf Klick; der Filter steht in der URL */
export function RankingSection({ all, months }: { all: ApiState<RankingResponse>; months: number | null }) {
  const [direction, setDirection] = useQueryParam<Filter>(
    'richtung',
    FILTERS.map((filter) => filter.value),
    'alle',
  );
  const filtered = useApi<RankingResponse>(direction === 'alle' ? null : `/api/ranking?limit=${RANKING_LIMIT}&direction=${direction}`);
  const ranking = direction === 'alle' ? all : filtered;
  const span = months === null ? '' : ` in ${months} Monaten`;
  const share = ranking.status === 'ok' && direction === 'alle' ? northShare(ranking.data) : null;

  return (
    <Section
      id="rangliste"
      title="Die Rangliste der Unzuverlässigen"
      lead={`Anteil der Fahrten${span}, die ausgefallen oder mindestens sechs Minuten zu spät waren.${share === null ? '' : ` ${share}`}`}
      aside={
        <div className="flex flex-wrap gap-2" role="group" aria-label="Richtung">
          {FILTERS.map((filter) => (
            <button
              key={filter.label}
              type="button"
              aria-pressed={filter.value === direction}
              onClick={() => setDirection(filter.value)}
              className={`min-h-11 rounded-full border-2 border-hero px-4 text-sm font-semibold dark:border-line ${
                filter.value === direction ? 'bg-hero text-white dark:bg-hero-card' : ''
              }`}
            >
              {filter.label}
            </button>
          ))}
        </div>
      }
    >
      {ranking.status !== 'ok' ? (
        <Pending failed={ranking.status === 'error'} height={220} />
      ) : (
        <ol aria-label="Rangliste" className="grid gap-x-8 border-t-2 border-hero sm:grid-cols-2 lg:grid-cols-3 dark:border-line">
          {ranking.data.trains.map((row, index) => {
            const red = (row.problemRate ?? 0) >= RED.train;
            return (
              <li key={row.train.id} className="relative flex items-center gap-4 border-b border-line py-4">
                <span className={`w-8 font-display text-4xl font-bold ${index === 0 ? 'text-problem' : ''}`}>{index + 1}</span>
                <div className="min-w-0 flex-1">
                  <a href={`/zug/${row.train.id}`} className={`flex flex-wrap items-baseline gap-x-2 after:absolute after:inset-0 ${ROW_LINK}`}>
                    <span className="font-figures tabular-nums text-lg font-semibold">{row.train.time}</span>
                    <span className="text-sm">{row.train.destination}</span>
                  </a>
                  <p className="mb-1 font-figures tabular-nums text-[11px] text-muted">{row.train.type}</p>
                  <Bar value={row.problemRate} red={red} />
                </div>
                <span className="w-14 text-right font-figures tabular-nums text-lg font-bold">{percent(row.problemRate)}</span>
              </li>
            );
          })}
        </ol>
      )}
    </Section>
  );
}
