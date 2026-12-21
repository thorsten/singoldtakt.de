import { useState } from 'react';
import type { HeroResponse, PeriodName } from '../../api/types';
import { PERIOD_LABELS, heroText } from '../../home/heroText';

const ORDER: PeriodName[] = ['morning', 'midday', 'evening', 'night'];

/** Kopf nach Tageszeit: die aktuelle Tageszeit vorgewählt, die anderen per Knopf */
export function Hero({ hero, months, stationRate }: { hero: HeroResponse; months: number | null; stationRate: number | null }) {
  const [period, setPeriod] = useState<PeriodName>(hero.current);
  const text = heroText(hero, period, months, stationRate);

  return (
    <div className="container-page pb-14 pt-6">
      <div className="flex flex-wrap items-center gap-2" role="group" aria-label="Tageszeit">
        <span className="mr-2 font-figures tabular-nums text-xs uppercase tracking-widest text-hero-muted">Tageszeit</span>
        {ORDER.map((name) => (
          <button
            key={name}
            type="button"
            aria-pressed={name === period}
            onClick={() => setPeriod(name)}
            className={`min-h-11 rounded-full border px-4 text-sm font-semibold transition-colors ${
              name === period ? 'border-sun bg-sun text-hero' : 'border-hero-line text-white hover:bg-hero-card'
            }`}
          >
            {PERIOD_LABELS[name]}
          </button>
        ))}
      </div>
      <div className="mt-10 grid items-center gap-8 lg:grid-cols-2">
        <div>
          <p className="font-figures tabular-nums text-xs uppercase tracking-widest text-sun">{text.kicker}</p>
          <p className="mt-2 font-display text-[96px] font-bold leading-none text-sun sm:text-[160px]" aria-live="polite">
            {text.figure ?? '–'}
          </p>
        </div>
        <div>
          <h1 className="text-3xl font-bold leading-tight text-white sm:text-[40px]">{text.headline}</h1>
          <p className="mt-4 text-lg text-hero-muted">{text.text}</p>
        </div>
      </div>
    </div>
  );
}
