import type { TrainResponse } from '../../api/types';
import { useApi } from '../../api/useApi';
import { weekdayDelay } from '../../home/heroText';
import { RED } from '../../home/thresholds';
import { WEEKDAYS, nickname, percent, shortStation } from '../../lib/format';
import { Bar } from './Bars';
import { Pending, Section } from './Section';

/** Der schlechteste Zug der Rangliste nach Wochentag */
export function TrainDays({ trainId }: { trainId: number | null }) {
  const train = useApi<TrainResponse>(trainId === null ? null : `/api/trains/${trainId}`);
  if (trainId === null) {
    return null;
  }
  if (train.status !== 'ok') {
    return (
      <Section title="Der schlechteste Zug, Tag für Tag">
        <Pending failed={train.status === 'error'} height={230} />
      </Section>
    );
  }

  const info = train.data.train;
  const name = nickname(info.time);
  const delay = weekdayDelay(train.data.weekdays);
  const lead = `${info.type} um ${info.time} nach ${shortStation(info.destination)}, Fahrten mit Ärger.${
    delay === null ? '' : ` Werktags ist er im Schnitt ${delay} zu spät.`
  }`;

  return (
    <Section title={`${name === null ? `Der ${info.type} um ${info.time}` : `Der ${name}`}, Tag für Tag`} lead={lead}>
      <dl className="border-t-2 border-hero pt-3 dark:border-line">
        {train.data.weekdays.map((day) => (
          <div key={day.weekday} className="flex items-center gap-3 py-1">
            <dt className="w-8 font-figures tabular-nums text-xs font-bold">{WEEKDAYS[day.weekday - 1]}</dt>
            <dd className="flex flex-1 items-center gap-3">
              <Bar value={day.problemRate} red={(day.problemRate ?? 0) >= RED.weekday} />
              <span className="w-14 shrink-0 text-right font-figures tabular-nums text-xs font-bold">{percent(day.problemRate)}</span>
            </dd>
          </div>
        ))}
      </dl>
      <p className="mt-4 text-sm">
        <a className="text-link underline" href={`/zug/${info.id}`}>
          Alle Zahlen zu diesem Zug
        </a>
      </p>
    </Section>
  );
}
