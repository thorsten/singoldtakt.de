import { useEffect } from 'react';
import type { TrainResponse } from '../api/types';
import { useApi } from '../api/useApi';
import { Bar, Columns } from '../components/home/Bars';
import { Pending, Section } from '../components/home/Section';
import { BUFFER_LABELS, BUFFER_RED, bufferLead, bufferLines } from '../home/bufferText';
import { weekdayDelay } from '../home/heroText';
import { RED } from '../home/thresholds';
import { WEEKDAYS, clock, decimal, integer, monthInitial, monthName, monthsBetween, percent, shortStation } from '../lib/format';
import { NotFoundPage } from './NotFoundPage';

const DATE = new Intl.DateTimeFormat('de-DE', { timeZone: 'Europe/Berlin', weekday: 'short', day: '2-digit', month: '2-digit', year: 'numeric' });

/** Ergebnis einer Fahrt in Worten */
export function outcome(trip: TrainResponse['recent'][number]): string {
  if (trip.canceled) {
    return 'ausgefallen';
  }
  if (trip.delayMin <= 0) {
    return 'pünktlich';
  }
  return `+${trip.delayMin} min`;
}

/** Ein Zug im Detail: Quote gesamt, nach Wochentag, nach Monat, letzte Fahrten (docs/PLAN.md Abschnitt 7) */
export function TrainPage({ id }: { id: number }) {
  const train = useApi<TrainResponse>(`/api/trains/${id}`);

  useEffect(() => {
    if (train.status === 'ok') {
      const info = train.data.train;
      document.title = `${info.type} ${info.time} nach ${info.destination ?? '?'} – SingoldTakt`;
    }
  }, [train]);

  if (train.status === 'error') {
    return <NotFoundPage />;
  }
  if (train.status === 'loading') {
    return (
      <div className="min-h-[100svh] bg-hero">
        <div className="container-page">
          <Pending failed={false} height={320} />
        </div>
      </div>
    );
  }

  const { train: info, total, weekdays, months, recent, period, buffer } = train.data;
  const lines = bufferLines(buffer);
  const monthCount = monthsBetween(period.from, period.until);
  const delay = weekdayDelay(weekdays);
  const facts: Array<[string, string]> = [
    ['Fahrten', integer(total.trips)],
    ['Ausgefallen', percent(total.cancelRate, true)],
    ['Im Schnitt zu spät', total.avgDelay === null ? '–' : `${decimal(total.avgDelay)} min`],
    ['Zuletzt gefahren', DATE.format(new Date(info.lastSeen))],
  ];

  return (
    <>
      <div className="bg-hero pb-14 pt-6 text-white">
        <div className="container-page">
          <p className="font-figures tabular-nums text-xs uppercase tracking-widest text-sun">
            Ab Schwabmünchen · {info.direction === 'augsburg' ? 'nach Augsburg' : 'Richtung Süden'}
          </p>
          <h1 className="mt-3 text-4xl font-bold sm:text-5xl">
            {info.type} {info.time} nach {shortStation(info.destination)}
          </h1>
          <div className="mt-8 grid items-end gap-8 lg:grid-cols-2">
            <p>
              <span className="block font-display text-[96px] font-bold leading-none text-sun sm:text-[140px]">
                {percent(total.problemRate)}
              </span>
              <span className="mt-2 block text-lg text-hero-muted">
                der Fahrten{monthCount === null ? '' : ` in ${monthCount} Monaten`} zu spät oder ganz weg.
              </span>
            </p>
            <dl className="grid grid-cols-2 gap-6">
              {facts.map(([label, value]) => (
                <div key={label}>
                  <dt className="text-sm text-hero-muted">{label}</dt>
                  <dd className="font-figures tabular-nums text-2xl font-bold">{value}</dd>
                </div>
              ))}
            </dl>
          </div>
        </div>
      </div>

      <div className="container-page space-y-16 py-16">
        <div className="grid gap-16 lg:grid-cols-2">
          <Section
            title="Nach Wochentag"
            lead={`Fahrten mit Ärger.${delay === null ? '' : ` Werktags im Schnitt ${delay} zu spät.`}`}
          >
            <dl className="border-t-2 border-hero pt-3 dark:border-line">
              {weekdays.map((day) => (
                <div key={day.weekday} className="flex items-center gap-3 py-1">
                  <dt className="w-8 font-figures tabular-nums text-xs font-bold">{WEEKDAYS[day.weekday - 1]}</dt>
                  <dd className="flex flex-1 items-center gap-3">
                    <Bar value={day.problemRate} red={(day.problemRate ?? 0) >= RED.weekday} />
                    <span className="w-14 shrink-0 text-right font-figures tabular-nums text-xs font-bold">{percent(day.problemRate)}</span>
                  </dd>
                </div>
              ))}
            </dl>
          </Section>
          <Section title="Monat für Monat" lead="Fahrten mit Ärger je Monat.">
            <Columns
              height={200}
              caption="Anteil der Fahrten mit Ärger je Monat"
              columns={months.map((month) => ({
                key: month.month,
                label: monthInitial(month.month),
                value: month.problemRate,
                red: (month.problemRate ?? 0) >= RED.train,
                showValue: true,
                description: `${monthName(month.month)}: ${percent(month.problemRate, true)}`,
              }))}
            />
          </Section>
        </div>

        <Section title="Wie viel Puffer?" lead={bufferLead(buffer)}>
          <div className="grid gap-10 lg:grid-cols-2">
            {lines.length > 0 && (
              <dl className="grid content-start gap-4 border-t-2 border-hero pt-4 dark:border-line">
                {lines.map(([share, text]) => (
                  <div key={share} className="flex items-baseline gap-4">
                    <dt className="w-24 shrink-0 font-figures tabular-nums text-2xl font-bold">{share}</dt>
                    <dd>Fahrten {text}</dd>
                  </div>
                ))}
              </dl>
            )}
            <dl aria-label="Fahrten nach Verspätung" className="border-t-2 border-hero pt-3 dark:border-line">
              {buffer.classes.map((entry) => (
                <div key={entry.class} className="flex items-center gap-3 py-1">
                  <dt className="w-28 shrink-0 text-sm">{BUFFER_LABELS[entry.class]}</dt>
                  <dd className="flex flex-1 items-center gap-3">
                    <Bar value={entry.rate} red={BUFFER_RED.has(entry.class)} />
                    <span className="w-14 shrink-0 text-right font-figures tabular-nums text-xs font-bold">{percent(entry.rate)}</span>
                  </dd>
                </div>
              ))}
            </dl>
          </div>
        </Section>

        <Section title="Die letzten Fahrten" lead="Planmäßige Abfahrt und was daraus wurde. Ab sechs Minuten zählt eine Fahrt als zu spät.">
          <table className="w-full border-t-2 border-hero text-left dark:border-line">
            <thead>
              <tr className="font-figures tabular-nums text-[11px] uppercase tracking-widest text-muted">
                <th scope="col" className="py-3 font-semibold">Tag</th>
                <th scope="col" className="py-3 font-semibold">Ab</th>
                <th scope="col" className="py-3 font-semibold">Ergebnis</th>
                <th scope="col" className="hidden py-3 font-semibold sm:table-cell">Quelle</th>
              </tr>
            </thead>
            <tbody>
              {recent.map((trip) => (
                <tr key={trip.planned} className="border-b border-line">
                  <td className="py-3 pr-3">{DATE.format(new Date(trip.planned))}</td>
                  <td className="py-3 pr-3 font-figures tabular-nums">{clock(trip.planned)}</td>
                  <td className={`py-3 pr-3 ${trip.problem ? 'font-bold text-problem' : ''}`}>
                    {outcome(trip)}
                    {trip.parts > 1 && <span className="ml-2 text-xs font-normal text-muted">{trip.parts} Zugteile</span>}
                  </td>
                  <td className="hidden py-3 text-sm text-muted sm:table-cell">{trip.source === 'live' ? 'Live' : 'Archiv'}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </Section>

        <p className="text-sm text-muted">
          Zugnummern in diesem Zeitraum: {info.numbers.join(', ')}. Wie ein Zug über Fahrplanwechsel hinweg wiedererkannt wird,
          steht in der <a className="text-link underline" href="/methodik">Methodik</a>.
        </p>
      </div>
    </>
  );
}
