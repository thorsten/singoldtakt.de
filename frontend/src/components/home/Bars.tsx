/** Waagerechter Balken für eine Quote (0–100), rot ab der Schwelle. Rein dekorativ, der Wert steht daneben. */
export function Bar({ value, red }: { value: number | null; red: boolean }) {
  const width = Math.max(0, Math.min(100, value ?? 0));
  return (
    <div className="h-2.5 w-full bg-track" aria-hidden="true">
      <div className={`h-full ${red ? 'bg-problem' : 'bg-bar'}`} style={{ width: `${width}%` }} />
    </div>
  );
}

export interface Column {
  key: string;
  label: string;
  value: number | null;
  red: boolean;
  /** Wert über der Säule zeigen */
  showValue: boolean;
  /** Einheit hinter dem gezeigten Wert, z. B. " %" */
  unit?: string;
  /** Text für Screenreader, z. B. "November 2025: 21,5 %" */
  description: string;
}

/** Senkrechte Säulen (Monate, Stunden); die Werte stehen zusätzlich als Liste für Screenreader */
export function Columns({ columns, height, caption }: { columns: Column[]; height: number; caption: string }) {
  const max = Math.max(1, ...columns.map((column) => column.value ?? 0));
  return (
    <figure>
      <figcaption className="sr-only">{caption}</figcaption>
      <ul className="sr-only">
        {columns.map((column) => (
          <li key={column.key}>{column.description}</li>
        ))}
      </ul>
      <div className="flex items-end gap-1 sm:gap-1.5" style={{ height }} aria-hidden="true">
        {columns.map((column) => (
          <div key={column.key} className="flex h-full min-w-0 flex-1 flex-col justify-end">
            {column.showValue && (
              <span className="mb-1 whitespace-nowrap text-center font-figures tabular-nums text-[11px] font-bold">{Math.round(column.value ?? 0)}
                {column.unit ?? ''}
              </span>
            )}
            <div
              className={column.red ? 'bg-problem' : 'bg-bar'}
              style={{ height: `${((column.value ?? 0) / max) * 85}%` }}
            />
          </div>
        ))}
      </div>
      <div className="mt-2 flex gap-1 sm:gap-1.5" aria-hidden="true">
        {columns.map((column) => (
          <span key={column.key} className="min-w-0 flex-1 text-center font-figures tabular-nums text-[11px] text-muted">
            {column.label}
          </span>
        ))}
      </div>
    </figure>
  );
}
