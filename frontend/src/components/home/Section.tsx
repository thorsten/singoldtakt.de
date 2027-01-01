import type { ReactNode } from 'react';

/** Abschnitt der Startseite mit Überschrift, Unterzeile und optionalem Element rechts (Filter, Hinweis). */
export function Section({
  id,
  title,
  lead,
  aside,
  children,
}: {
  id?: string;
  title: string;
  lead?: ReactNode;
  aside?: ReactNode;
  children: ReactNode;
}) {
  const headingId = id === undefined ? undefined : `${id}-titel`;
  return (
    <section id={id} aria-labelledby={headingId} className="scroll-mt-4">
      <div className="mb-5 flex flex-wrap items-end justify-between gap-4">
        <div className="max-w-2xl">
          <h2 id={headingId} className="text-2xl font-bold leading-tight sm:text-[28px]">
            {title}
          </h2>
          {lead !== undefined && <p className="mt-2 text-muted">{lead}</p>}
        </div>
        {aside}
      </div>
      {children}
    </section>
  );
}

/** Link einer Zeile auf die Zugseite: schon ohne Hover als Link erkennbar */
export const ROW_LINK = 'underline decoration-muted/50 underline-offset-4 hover:decoration-current';

/** Platzhalter beim Laden oder Hinweis bei Fehlern, mit fester Höhe gegen Layoutsprünge */
export function Pending({ failed, height }: { failed: boolean; height: number }) {
  return (
    <div className="flex items-center text-sm text-muted" style={{ minHeight: height }} role={failed ? 'alert' : 'status'}>
      {failed ? 'Die Zahlen lassen sich gerade nicht laden. Bitte später noch einmal versuchen.' : 'Lädt …'}
    </div>
  );
}
