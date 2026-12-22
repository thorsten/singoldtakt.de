import { useState } from 'react';
import type { ConnectionRow, ConnectionTrain, ConnectionsResponse } from '../api/types';
import { useApi } from '../api/useApi';
import { Bar } from '../components/home/Bars';
import { Pending } from '../components/home/Section';
import { decimal, percent, shortStation } from '../lib/format';
import { ProsePage } from './ProsePage';

type Way = 'hin' | 'rueck';

const WAYS: Array<{ value: Way; label: string }> = [
  { value: 'hin', label: 'Nach München' },
  { value: 'rueck', label: 'Aus München' },
];

const DATE = new Intl.DateTimeFormat('de-DE', { day: 'numeric', month: 'long', year: 'numeric' });

/** Rot, wenn der Anschluss seltener als in drei von vier Fällen klappt */
const RED_BELOW = 75;

function train(item: ConnectionTrain): string {
  return `${item.line ?? item.type ?? '?'} ${item.time}`;
}

/** "1 von 3" oder ein Gedankenstrich ohne bewertbare Fahrt */
export function share(row: ConnectionRow): string {
  const evaluated = row.reached + row.missed;
  return evaluated === 0 ? '–' : `${row.reached} von ${evaluated}`;
}

/** Anschluss in Augsburg Hbf nach und aus München (docs/PLAN.md Phase 7) */
export function ConnectionPage() {
  const data = useApi<ConnectionsResponse>('/api/connections');
  const [way, setWay] = useState<Way>('hin');

  return (
    <ProsePage title="Anschluss in Augsburg">
      {data.status !== 'ok' ? (
        <Pending failed={data.status === 'error'} height={420} />
      ) : (
        <>
          <p>
            Wie oft klappt der Umstieg in Augsburg Hbf? Gezählt wird der Nahverkehr nach und aus München. Ein Anschluss ist
            erreicht, wenn er fährt und mindestens {data.data.changeMinutes} Minuten nach der tatsächlichen Ankunft abfährt;
            sonst zählt der nächste Zug, der noch klappt.
          </p>
          <p className="text-sm text-muted">
            Ausgewertet vom {DATE.format(new Date(`${data.data.from}T12:00:00Z`))} bis zum{' '}
            {DATE.format(new Date(`${data.data.until}T12:00:00Z`))}. Die Abfahrten in Augsburg sammelt Singoldtakt seit dem
            21. Dezember 2026; die Umstiege davor stammen aus dem Archiv, das jeden Monat den Vormonat nachliefert.
          </p>
          <div className="flex flex-wrap gap-2 pt-2" role="group" aria-label="Richtung">
            {WAYS.map((item) => (
              <button
                key={item.value}
                type="button"
                aria-pressed={item.value === way}
                onClick={() => setWay(item.value)}
                className={`min-h-11 rounded-full border-2 border-hero px-4 text-sm font-semibold dark:border-line ${
                  item.value === way ? 'bg-hero text-white dark:bg-hero-card' : ''
                }`}
              >
                {item.label}
              </button>
            ))}
          </div>
          <Table rows={data.data.directions[way]} way={way} />
        </>
      )}
    </ProsePage>
  );
}

function Table({ rows, way }: { rows: ConnectionRow[]; way: Way }) {
  if (rows.length === 0) {
    return <p>Noch keine ausgewerteten Umstiege.</p>;
  }
  return (
    <div className="overflow-x-auto">
      <table className="w-full min-w-[520px] text-left tabular-nums">
        <thead>
          <tr className="text-sm text-muted">
            <th scope="col" className="py-2 pr-3 font-semibold">{way === 'hin' ? 'Ab Schwabmünchen' : 'Aus München'}</th>
            <th scope="col" className="py-2 pr-3 font-semibold">An Augsburg</th>
            <th scope="col" className="py-2 pr-3 font-semibold">Anschluss</th>
            <th scope="col" className="py-2 pr-3 font-semibold">Erreicht</th>
            <th scope="col" className="py-2 text-right font-semibold">Im Schnitt später</th>
          </tr>
        </thead>
        <tbody>
          {rows.map((row) => {
            const red = row.reachedRate !== null && row.reachedRate < RED_BELOW;
            return (
              <tr key={`${row.feeder.time}-${row.feeder.line ?? ''}`} className="border-t border-line align-top">
                <td className="py-3 pr-3">
                  <span className="font-semibold">{train(row.feeder)}</span>
                  <span className="block text-xs text-muted">
                    {way === 'hin' ? `nach ${shortStation(row.feeder.destination)}` : `von ${shortStation(row.feeder.origin)}`}
                  </span>
                </td>
                <td className="py-3 pr-3">{row.arrival}</td>
                <td className="py-3 pr-3">
                  {row.connection === null ? (
                    <span className="text-muted">kein Zug</span>
                  ) : (
                    <>
                      <span className="font-semibold">{train(row.connection)}</span>
                      <span className="block text-xs text-muted">nach {shortStation(row.connection.destination)}</span>
                    </>
                  )}
                </td>
                <td className="py-3 pr-3">
                  <div className="flex items-center gap-3">
                    <div className="w-20">
                      <Bar value={row.reachedRate} red={red} />
                    </div>
                    <span className={red ? 'font-bold text-problem' : ''}>{share(row)}</span>
                  </div>
                  {row.reachedRate !== null && <span className="text-xs text-muted">{percent(row.reachedRate)}</span>}
                </td>
                <td className="py-3 text-right">{row.avgWait === null ? '–' : `${decimal(row.avgWait)} min`}</td>
              </tr>
            );
          })}
        </tbody>
      </table>
    </div>
  );
}
