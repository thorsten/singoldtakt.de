import type { StatusResponse } from '../api/types';
import { useApi } from '../api/useApi';
import { Pending } from '../components/home/Section';
import { clock, integer } from '../lib/format';
import { ProsePage } from './ProsePage';

const DAY = new Intl.DateTimeFormat('de-DE', { timeZone: 'Europe/Berlin', weekday: 'short', day: '2-digit', month: '2-digit' });
const DATE = new Intl.DateTimeFormat('de-DE', { day: 'numeric', month: 'long', year: 'numeric' });

function moment(iso: string): string {
  return `${DAY.format(new Date(iso))} ${clock(iso)}`;
}

/** "1230" → "20 h 30 min" */
export function duration(minutes: number): string {
  const hours = Math.floor(minutes / 60);
  const rest = minutes % 60;
  if (hours === 0) {
    return `${rest} min`;
  }
  return rest === 0 ? `${hours} h` : `${hours} h ${rest} min`;
}

/** Zustand der Daten: letzter Abruf, Abrufe je Tag, Lücken des Sammlers, Reichweite des Archivs (docs/PLAN.md Phase 6) */
export function StatusPage() {
  const status = useApi<StatusResponse>('/api/status');

  return (
    <ProsePage title="Status">
      {status.status !== 'ok' ? (
        <Pending failed={status.status === 'error'} height={480} />
      ) : (
        <StatusBody status={status.data} />
      )}
    </ProsePage>
  );
}

function StatusBody({ status }: { status: StatusResponse }) {
  const { collector } = status;
  return (
    <>
      <p className="flex items-center gap-2 text-lg">
        <span aria-hidden="true" className={`h-3 w-3 rounded-full ${collector.stale ? 'bg-problem' : 'bg-[#22c55e]'}`} />
        {collector.lastSuccess === null
          ? 'Der Sammler hat noch keine Abfahrtstafel abgerufen.'
          : `${collector.stale ? 'Veraltet: ' : ''}Letzter erfolgreicher Abruf ${moment(collector.lastSuccess)} Uhr.`}
      </p>
      <p>
        Der Sammler fragt alle fünf Minuten die Tafeln von OpenBoards ab. Liegt der letzte erfolgreiche Abruf mehr als{' '}
        {collector.staleAfterMinutes} Minuten zurück, gilt er als veraltet, und der Betreiber bekommt eine Warnung.
      </p>

      <h2>Abrufe je Tag</h2>
      <table className="w-full text-left">
        <thead>
          <tr className="text-sm text-muted">
            <th scope="col" className="py-2 font-semibold">Tag</th>
            <th scope="col" className="py-2 text-right font-semibold">Abrufe</th>
            <th scope="col" className="py-2 text-right font-semibold">erfolgreich</th>
            <th scope="col" className="py-2 text-right font-semibold">Fehler</th>
          </tr>
        </thead>
        <tbody className="tabular-nums">
          {status.days.map((day) => (
            <tr key={day.date} className="border-t border-line">
              <td className="py-2">{DAY.format(new Date(`${day.date}T12:00:00Z`))}</td>
              <td className="py-2 text-right">{integer(day.requests)}</td>
              <td className="py-2 text-right">{integer(day.ok)}</td>
              <td className={`py-2 text-right ${day.failed > 0 ? 'font-bold text-problem' : ''}`}>{integer(day.failed)}</td>
            </tr>
          ))}
        </tbody>
      </table>

      <h2>Lücken</h2>
      {status.gaps.length === 0 ? (
        <p>Keine Lücke über {status.gapMinutes} Minuten in diesem Zeitraum.</p>
      ) : (
        <>
          <p>Zeiten ohne erfolgreiche Abfahrtstafel, länger als {status.gapMinutes} Minuten. Das Archiv füllt sie später auf.</p>
          <ul className="list-disc space-y-1 pl-6 tabular-nums">
            {status.gaps.map((gap) => (
              <li key={gap.from}>
                {moment(gap.from)} bis {gap.until === null ? 'jetzt' : moment(gap.until)} ({duration(gap.minutes)})
              </li>
            ))}
          </ul>
        </>
      )}

      <h2>Archiv</h2>
      <p>
        {status.archiveUntil === null
          ? 'Noch keine Daten aus dem Archiv.'
          : `Das Archiv reicht bis zum ${DATE.format(new Date(`${status.archiveUntil}T12:00:00Z`))}; der nächste Monat kommt Anfang des Folgemonats dazu.`}
        {status.period.from !== null && status.period.until !== null
          ? ` Ausgewertet sind Fahrten vom ${DATE.format(new Date(`${status.period.from}T12:00:00Z`))} bis zum ${DATE.format(new Date(`${status.period.until}T12:00:00Z`))}.`
          : ''}
      </p>
    </>
  );
}
