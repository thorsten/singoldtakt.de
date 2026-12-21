import { useEffect, useState } from 'react';
import type { CompareResponse, HeroResponse, RankingResponse, StationResponse } from '../api/types';
import { useApi } from '../api/useApi';
import { CompareSection } from '../components/home/CompareSection';
import { DepartureBoard } from '../components/home/DepartureBoard';
import { Hero } from '../components/home/Hero';
import { NumberBand } from '../components/home/NumberBand';
import { RANKING_LIMIT, RankingSection } from '../components/home/RankingSection';
import { Pending } from '../components/home/Section';
import { StationHours, StationMonths } from '../components/home/StationCharts';
import { TrainDays } from '../components/home/TrainDays';
import { monthsBetween } from '../lib/format';

/** Startseite nach docs/design/referenz.html; jede Zahl kommt aus der API. */
export function HomePage() {
  const hero = useApi<HeroResponse>('/api/hero');
  const months = useApi<StationResponse<'month'>>('/api/station/months');
  const hours = useApi<StationResponse<'hour'>>('/api/station/hours');
  const compare = useApi<CompareResponse>('/api/compare');
  const ranking = useApi<RankingResponse>(`/api/ranking?limit=${RANKING_LIMIT}`);

  const coreLoading = [hero, months, compare, ranking].some((state) => state.status === 'loading');
  const rest = useAfterPaint(!coreLoading);

  // Erst zeigen, wenn die Kerndaten da sind (der Server lädt sie per preload vor): Abschnitte, die nacheinander
  // erscheinen, würden die Seite verschieben. Der Platzhalter hält den Footer bis dahin aus dem Bild.
  if (coreLoading) {
    return (
      <div className="min-h-[100svh] bg-hero">
        <div className="container-page">
          <Pending failed={false} height={420} />
        </div>
      </div>
    );
  }

  const period = months.status === 'ok' ? months.data.period : hero.status === 'ok' ? hero.data.period : null;
  const monthCount = period === null ? null : monthsBetween(period.from, period.until);
  const stationRate = months.status === 'ok' ? months.data.total.problemRate : null;
  const worstId = ranking.status === 'ok' ? (ranking.data.trains[0]?.train.id ?? null) : null;

  return (
    <>
      <div className="bg-hero text-white">
        {hero.status === 'ok' ? (
          <Hero hero={hero.data} months={monthCount} stationRate={stationRate} />
        ) : (
          <div className="container-page">
            <Pending failed={hero.status === 'error'} height={420} />
          </div>
        )}
      </div>
      {!rest ? (
        // Platz für den Rest, bis der Kopf gezeichnet ist
        <div className="min-h-[100svh]" />
      ) : (
        <>
          {months.status === 'ok' && (
            <NumberBand total={months.data.total} compare={compare.status === 'ok' ? compare.data : null} months={monthCount} />
          )}
          <div className="container-page space-y-20 py-16">
            <DepartureBoard period={hero.status === 'ok' ? hero.data.current : 'evening'} />
            <RankingSection all={ranking} months={monthCount} />
            {compare.status === 'ok' && <CompareSection compare={compare.data} months={monthCount} />}
            <div className="grid gap-16 lg:grid-cols-2">
              <TrainDays trainId={worstId} />
              {months.status === 'ok' && <StationMonths months={months.data} />}
            </div>
            {hours.status === 'ok' && <StationHours hours={hours.data} months={monthCount} />}
          </div>
        </>
      )}
    </>
  );
}

/**
 * true ab dem Frame nach dem ersten Zeichnen, sobald ready gilt. Der Kopf (größtes Element) erscheint so allein; der
 * Rest mit seinen Schriften und Anfragen (Tafel, Zugdetail) folgt einen Frame später.
 */
export function useAfterPaint(ready: boolean): boolean {
  const [after, setAfter] = useState(false);
  useEffect(() => {
    if (!ready || after) {
      return undefined;
    }
    let timeout: ReturnType<typeof setTimeout> | undefined;
    const frame = requestAnimationFrame(() => {
      timeout = setTimeout(() => setAfter(true), 0);
    });
    return () => {
      cancelAnimationFrame(frame);
      if (timeout !== undefined) {
        clearTimeout(timeout);
      }
    };
  }, [ready, after]);

  return after;
}
