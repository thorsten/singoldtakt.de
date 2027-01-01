import type { HeroResponse, PeriodName } from '../../api/types';
import { PERIOD_HOURS, PERIOD_LABELS, heroText } from '../../home/heroText';
import { useQueryParam } from '../../lib/useQueryParam';

const ORDER: PeriodName[] = ['morning', 'midday', 'evening', 'night'];

/** Wert in der URL (?tageszeit=abends) */
const SLUGS: Record<PeriodName, string> = { morning: 'morgens', midday: 'mittags', evening: 'abends', night: 'nachts' };

/** Kopf nach Tageszeit: die aktuelle Tageszeit vorgewählt, die anderen per Knopf; die Wahl steht in der URL */
export function Hero({ hero, months, stationRate }: { hero: HeroResponse; months: number | null; stationRate: number | null }) {
  const [slug, setSlug] = useQueryParam(
    'tageszeit',
    ORDER.map((name) => SLUGS[name]),
    SLUGS[hero.current],
  );
  const period = ORDER.find((name) => SLUGS[name] === slug) ?? hero.current;
  const text = heroText(hero, period, months, stationRate);

  return (
    <div className="container-page pb-14 pt-6">
      <div className="flex flex-wrap items-center gap-2" role="group" aria-label="Tageszeit">
        {ORDER.map((name) => (
          <button
            key={name}
            type="button"
            aria-pressed={name === period}
            title={PERIOD_HOURS[name]}
            onClick={() => setSlug(SLUGS[name])}
            className={`min-h-11 rounded-full border px-4 text-sm font-semibold transition-colors ${
              name === period ? 'border-sun bg-sun text-hero' : 'border-hero-line text-white hover:bg-hero-card'
            }`}
          >
            {PERIOD_LABELS[name]}
          </button>
        ))}
      </div>
      <div className="mt-10 grid items-center gap-8 lg:grid-cols-2">
        <p className="font-display text-[96px] font-bold leading-none text-sun sm:text-[160px]" aria-live="polite">
          {text.figure ?? '–'}
        </p>
        <div>
          <h1 className="text-3xl font-bold leading-tight text-white sm:text-[40px]">{text.headline}</h1>
          <p className="mt-4 text-lg text-hero-muted">{text.text}</p>
        </div>
      </div>
    </div>
  );
}
