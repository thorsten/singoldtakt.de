import type { RankedTrain, ReviewReady, ReviewResponse } from '../api/types';
import { useApi } from '../api/useApi';
import { Columns } from '../components/home/Bars';
import { CompareSection } from '../components/home/CompareSection';
import { Pending, Section } from '../components/home/Section';
import { extremeMonths, gapRanges, reviewHeadline } from '../home/reviewText';
import { RED } from '../home/thresholds';
import { decimal, integer, monthInitial, monthName, monthsBetween, percent, shortStation } from '../lib/format';
import { NotFoundPage } from './NotFoundPage';
import { ProsePage } from './ProsePage';

const LONG_DATE = new Intl.DateTimeFormat('de-DE', { timeZone: 'UTC', weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });

/** Rückblick auf ein Kalenderjahr; bis zur Freigabe ein Hinweis, wann er kommt */
export function ReviewPage({ year }: { year: number }) {
  const review = useApi<ReviewResponse>(`/api/review/${year}`);

  if (review.status === 'error') {
    return <NotFoundPage />;
  }
  if (review.status === 'loading') {
    return (
      <div className="min-h-[100svh] bg-hero">
        <div className="container-page">
          <Pending failed={false} height={320} />
        </div>
      </div>
    );
  }
  if (review.data.status === 'pending') {
    return (
      <ProsePage title={`Rückblick ${year}`}>
        <p>
          Der Rückblick auf {year} erscheint, sobald das Jahr vorbei ist und die Daten für Dezember aus dem Archiv importiert
          sind, meist Anfang Januar. Bis dahin fehlen die Tage, bevor der eigene Sammler lief.
        </p>
        <p>
          Wie gezählt wird, steht in der <a href="/methodik">Methodik</a>.
        </p>
      </ProsePage>
    );
  }

  return <Review review={review.data} />;
}

function Review({ review }: { review: ReviewReady }) {
  const { year, total, months, worstDay, gaps, trains, minTrips, period } = review;
  const extremes = extremeMonths(months);
  const ranges = gapRanges(gaps);
  const facts: Array<[string, string]> = [
    ['Fahrten', integer(total.trips)],
    ['Ausgefallen', percent(total.cancelRate, true)],
    ['Im Schnitt zu spät', total.avgDelay === null ? '–' : `${decimal(total.avgDelay)} min`],
    ['Tage ohne Daten', integer(gaps.length)],
  ];

  return (
    <>
      <div className="bg-hero pb-14 pt-6 text-white">
        <div className="container-page">
          <p className="font-figures tabular-nums text-xs uppercase tracking-widest text-sun">Rückblick {year} · Ab Schwabmünchen</p>
          <h1 className="mt-3 max-w-3xl text-4xl font-bold sm:text-5xl">{reviewHeadline(total)}</h1>
          <div className="mt-8 grid items-end gap-8 lg:grid-cols-2">
            <p>
              <span className="block font-display text-[96px] font-bold leading-none text-sun sm:text-[140px]">
                {percent(total.problemRate)}
              </span>
              <span className="mt-2 block text-lg text-hero-muted">
                der {integer(total.trips)} Fahrten {year} zu spät oder ganz weg.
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
            title="Monat für Monat"
            lead={
              extremes === null
                ? 'Fahrten mit Ärger je Monat.'
                : `Am besten lief der ${monthName(extremes.best.month)} mit ${percent(extremes.best.problemRate, true)}, am schlechtesten der ${monthName(extremes.worst.month)} mit ${percent(extremes.worst.problemRate, true)}.`
            }
          >
            <Columns
              height={200}
              caption={`Anteil der Fahrten mit Ärger je Monat ${year}`}
              columns={months.map((month) => ({
                key: month.month,
                label: monthInitial(month.month),
                value: month.problemRate,
                red: (month.problemRate ?? 0) >= RED.month,
                showValue: true,
                description: `${monthName(month.month)}: ${percent(month.problemRate, true)}`,
              }))}
            />
          </Section>
          {worstDay !== null && (
            <Section title="Der schlimmste Tag" lead={LONG_DATE.format(new Date(`${worstDay.date}T00:00:00Z`))}>
              <p className="font-display text-5xl font-bold text-problem sm:text-6xl">
                {integer(worstDay.problems)} von {integer(worstDay.trips)}
              </p>
              <p className="mt-3 text-muted">
                Fahrten an diesem Tag kamen zu spät oder gar nicht
                {worstDay.canceled > 0 ? `, ${integer(worstDay.canceled)} davon fielen aus` : ''}. Kein Tag im Jahr hatte mehr.
                Woran es lag, sagen die Daten nicht.
              </p>
            </Section>
          )}
        </div>

        <Section title="Die Züge des Jahres" lead={`Gezählt nur Züge mit mindestens ${integer(minTrips)} Fahrten im Jahr.`}>
          <div className="grid gap-6 md:grid-cols-2">
            <TrainCard label="Am verlässlichsten" train={trains.best} dark={false} />
            <TrainCard label="Am wenigsten verlässlich" train={trains.worst} dark />
          </div>
        </Section>

        <CompareSection compare={{ period, directions: review.compare }} months={monthsBetween(period.from, period.until)} />

        <p className="text-sm text-muted">
          {ranges.length === 0 ? `Für jeden Tag ${year} liegen Fahrten vor.` : `Ohne Daten: ${ranges.join(', ')}.`} Pünktlich heißt
          weniger als sechs Minuten zu spät. Wie gezählt wird, steht in der{' '}
          <a className="text-link underline" href="/methodik">
            Methodik
          </a>
          .
        </p>
      </div>
    </>
  );
}

function TrainCard({ label, train, dark }: { label: string; train: RankedTrain | null; dark: boolean }) {
  return (
    <div className={dark ? 'bg-hero p-8 text-white' : 'border-2 border-hero p-8 dark:border-line'}>
      <h3 className={`font-figures tabular-nums text-xs uppercase tracking-widest ${dark ? 'text-sun' : 'text-muted'}`}>{label}</h3>
      {train === null ? (
        <p className="mt-4">Kein Zug hat genug Fahrten.</p>
      ) : (
        <>
          <p className="mt-4 text-2xl font-bold">
            <a className="underline underline-offset-4" href={`/zug/${train.train.id}`}>
              {train.train.type} {train.train.time} nach {shortStation(train.train.destination)}
            </a>
          </p>
          <p className={`mt-2 font-figures tabular-nums text-4xl font-bold sm:text-5xl ${dark ? 'text-sun' : ''}`}>
            {percent(train.problemRate, true)}
          </p>
          <p className={`mt-1 text-sm ${dark ? 'text-hero-muted' : 'text-muted'}`}>
            von {integer(train.trips)} Fahrten zu spät oder ganz weg
          </p>
        </>
      )}
    </div>
  );
}
