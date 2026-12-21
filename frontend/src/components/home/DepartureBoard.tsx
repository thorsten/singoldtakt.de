import type { BoardResponse, Departure, PeriodName } from '../../api/types';
import { useApi } from '../../api/useApi';
import { RED } from '../../home/thresholds';
import { clock, percent } from '../../lib/format';
import { Bar } from './Bars';
import { Pending, Section } from './Section';

const TITLES: Record<PeriodName, string> = {
  morning: 'Heute Morgen ab Gleis',
  midday: 'Heute Mittag ab Gleis',
  evening: 'Heute Abend ab Gleis',
  night: 'Heute Nacht ab Gleis',
};

/** Was die Anzeige sagt: Ausfall, Verspätung, Gleiswechsel */
export function status(departure: Departure): { text: string; red: boolean } {
  if (departure.canceled) {
    return { text: 'fällt aus', red: true };
  }
  const parts: string[] = [];
  const delay = departure.delayMin;
  if (delay !== null && delay > 0) {
    parts.push(`+${delay} min`);
  } else {
    parts.push(departure.timeType === 'SCHEDULE' || departure.timeType === null ? 'nach Plan' : 'pünktlich');
  }
  if (departure.platformChanged !== null) {
    parts.push(`Gleis ${departure.platformChanged}`);
  }
  return { text: parts.join(' · '), red: delay !== null && delay >= 6 };
}

export function DepartureBoard({ period }: { period: PeriodName }) {
  const board = useApi<BoardResponse>('/api/board');

  return (
    <Section
      id="heute"
      title={TITLES[period]}
      lead="Was die Anzeige sagt, und was der Zug übers Jahr wirklich gemacht hat."
      aside={
        board.status === 'ok' ? (
          <span className="border-2 border-hero px-2 py-1 font-figures tabular-nums text-xs font-bold dark:border-line">
            Live · Stand {clock(board.data.generatedAt)}
          </span>
        ) : undefined
      }
    >
      {board.status !== 'ok' ? (
        <Pending failed={board.status === 'error'} height={240} />
      ) : board.data.departures.length === 0 ? (
        <p className="border-t-2 border-hero py-6 text-muted dark:border-line">In den nächsten drei Stunden fährt kein Zug ab.</p>
      ) : (
        <div>
          <table className="w-full border-t-2 border-hero text-left dark:border-line">
            <thead>
              <tr className="font-figures tabular-nums text-[11px] uppercase tracking-widest text-muted">
                <th scope="col" className="py-3 font-semibold">Ab</th>
                <th scope="col" className="hidden py-3 font-semibold sm:table-cell">Zug</th>
                <th scope="col" className="py-3 font-semibold">Ziel</th>
                <th scope="col" className="py-3 font-semibold">Anzeige</th>
                <th scope="col" className="py-3 text-right font-semibold sm:text-left">
                  <span className="sm:hidden">Jahr</span>
                  <span className="hidden sm:inline">Übers Jahr zu spät oder weg</span>
                </th>
              </tr>
            </thead>
            <tbody>
              {board.data.departures.map((departure) => (
                <Row key={`${departure.planned}-${departure.number ?? ''}`} departure={departure} minTrips={board.data.minTrips} />
              ))}
            </tbody>
          </table>
        </div>
      )}
    </Section>
  );
}

function Row({ departure, minTrips }: { departure: Departure; minTrips: number }) {
  const shown = status(departure);
  const rate = departure.history?.problemRate ?? null;
  const red = rate !== null && rate >= RED.train;
  return (
    <tr className="border-b border-line">
      <td className="py-4 pr-2 font-figures tabular-nums text-lg font-semibold sm:pr-3 sm:text-2xl">{departure.time}</td>
      <td className="hidden py-4 font-figures tabular-nums text-xs sm:table-cell">{departure.type ?? '?'}</td>
      <td className="py-4 pr-3 font-bold [overflow-wrap:anywhere]">
        <span className="block font-figures tabular-nums text-[11px] font-normal text-muted sm:hidden">{departure.type ?? '?'}</span>
        {departure.history === null ? (
          (departure.destination ?? '?')
        ) : (
          <a href={`/zug/${departure.history.id}`} className="hover:underline">
            {departure.destination ?? '?'}
          </a>
        )}
      </td>
      <td className={`py-4 pr-2 text-sm sm:pr-3 ${shown.red ? 'font-bold text-problem' : ''}`}>{shown.text}</td>
      <td className="py-4 text-right sm:text-left">
        {departure.history === null ? (
          <span className="text-sm text-muted">weniger als {minTrips} Fahrten</span>
        ) : (
          <div className="flex items-center justify-end gap-4">
            <div className="hidden w-full sm:block">
              <Bar value={rate} red={red} />
            </div>
            <span className={`w-12 shrink-0 text-right font-figures tabular-nums font-bold sm:w-14 ${red ? 'text-problem sm:text-text' : ''}`}>
              {percent(rate)}
            </span>
          </div>
        )}
      </td>
    </tr>
  );
}
