import type { CompareResponse, Direction } from '../../api/types';
import { HEADLINE } from '../../home/thresholds';
import { percent } from '../../lib/format';
import { Section } from './Section';

function rate(compare: CompareResponse, direction: Direction, type: string): number | null {
  return compare.directions[direction].find((row) => row.type === type)?.problemRate ?? null;
}

/** BRB gegen RE je Richtung. Die Ursachen-Überschrift nur, wenn die Zahlen sie tragen (docs/PLAN.md 5.4). */
export function CompareSection({ compare, months }: { compare: CompareResponse; months: number | null }) {
  const north = { brb: rate(compare, 'augsburg', 'BRB'), re: rate(compare, 'augsburg', 'RE') };
  const south = { brb: rate(compare, 'sued', 'BRB'), re: rate(compare, 'sued', 'RE') };
  const northFactor = north.brb && north.re !== null ? north.re / north.brb : null;
  const southFactor = south.brb && south.re !== null ? south.re / south.brb : null;
  const cause =
    northFactor !== null &&
    southFactor !== null &&
    northFactor >= HEADLINE.reFactorNorth &&
    southFactor <= HEADLINE.reFactorSouth;
  const span = months === null ? '' : ` in ${months} Monaten`;

  return (
    <Section
      id="vergleich"
      title={cause ? 'Der RE bringt die Verspätung aus dem Allgäu mit.' : 'BRB gegen RE'}
      lead={
        cause
          ? `Fahrten mit Ärger${span}. Nach Augsburg liegt der RE weit hinter der BRB, nach Süden kaum. Die BRB hat nach Augsburg einen kurzen Anlauf, der RE kommt aus Lindau, Oberstdorf oder Kempten.`
          : `Fahrten mit Ärger${span}, nach Zugart und Richtung.`
      }
    >
      <div className="grid gap-6 md:grid-cols-2">
        <Card
          dark
          title="Nach Augsburg"
          brb={north.brb}
          re={north.re}
          note={north.brb !== null && north.re !== null && north.brb * 2 <= north.re ? 'Wer die Wahl hat, nimmt die BRB.' : null}
        />
        <Card
          dark={false}
          title="Nach Süden"
          brb={south.brb}
          re={south.re}
          note={southFactor !== null && southFactor <= HEADLINE.reFactorSouth ? 'Gleicher Start in Augsburg, fast gleiches Ergebnis.' : null}
        />
      </div>
    </Section>
  );
}

function Card({ dark, title, brb, re, note }: { dark: boolean; title: string; brb: number | null; re: number | null; note: string | null }) {
  return (
    <div className={dark ? 'bg-hero p-8 text-white' : 'border-2 border-hero p-8 dark:border-line'}>
      <h3 className={`font-figures tabular-nums text-xs uppercase tracking-widest ${dark ? 'text-sun' : 'text-muted'}`}>{title}</h3>
      <dl className="mt-4 flex flex-wrap gap-x-10 gap-y-4">
        <div className="flex flex-col-reverse">
          <dt className="text-sm">BRB</dt>
          <dd className={`font-figures tabular-nums text-4xl font-bold sm:text-5xl ${dark ? 'text-sun' : ''}`}>{percent(brb, true)}</dd>
        </div>
        <div className="flex flex-col-reverse">
          <dt className="text-sm">RE</dt>
          <dd className="font-figures tabular-nums text-4xl font-bold sm:text-5xl">{percent(re, true)}</dd>
        </div>
      </dl>
      {note !== null && <p className={`mt-6 text-sm ${dark ? 'text-hero-muted' : 'text-muted'}`}>{note}</p>}
    </div>
  );
}
