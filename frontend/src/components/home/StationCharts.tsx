import type { StationResponse } from '../../api/types';
import { RED } from '../../home/thresholds';
import { monthInitial, monthName, percent } from '../../lib/format';
import { Columns } from './Bars';
import { Section } from './Section';

/** Monatsverlauf des Bahnhofs */
export function StationMonths({ months }: { months: StationResponse<'month'> }) {
  const rows = months.rows;
  const first = rows[0];
  const last = rows[rows.length - 1];
  let lead = 'Alle Fahrten mit Ärger, Monat für Monat.';
  if (first !== undefined && last !== undefined && rows.length > 1) {
    const yearLater = rows.length === 13 ? 'ein Jahr später' : `im ${monthName(last.month)}`;
    lead += ` Von ${percent(first.problemRate)} im ${monthName(first.month)} auf ${percent(last.problemRate)} ${yearLater}.`;
  }

  return (
    <Section title="Ein Jahr am Bahnhof" lead={lead}>
      <Columns
        height={200}
        caption="Anteil der Fahrten mit Ärger je Monat"
        columns={rows.map((row) => ({
          key: row.month,
          label: monthInitial(row.month),
          value: row.problemRate,
          red: (row.problemRate ?? 0) >= RED.month,
          showValue: true,
          description: `${monthName(row.month)}: ${percent(row.problemRate, true)}`,
        }))}
      />
    </Section>
  );
}

/** Stunden mit weniger Fahrten bleiben weg (nachts fährt kaum etwas) */
const MIN_TRIPS_PER_HOUR = 30;

/** Tagesverlauf des Bahnhofs, ab 5 Uhr bis in die Nacht */
export function StationHours({ hours, months }: { hours: StationResponse<'hour'>; months: number | null }) {
  const rows = hours.rows
    .filter((row) => row.trips >= MIN_TRIPS_PER_HOUR)
    .sort((a, b) => ((a.hour + 19) % 24) - ((b.hour + 19) % 24));
  const span = months === null ? '' : `, ${months} Monate`;

  return (
    <Section title="Der Tag in Schwabmünchen" lead={`Fahrten mit Verspätung oder Ausfall, nach Stunde der Abfahrt${span}.`}>
      <Columns
        height={240}
        caption="Anteil der Fahrten mit Ärger je Stunde"
        columns={rows.map((row) => {
          const red = (row.problemRate ?? 0) >= RED.hour;
          return {
            key: String(row.hour),
            label: String(row.hour),
            unit: ' %',
            value: row.problemRate,
            red,
            showValue: red,
            description: `${row.hour} Uhr: ${percent(row.problemRate, true)}`,
          };
        })}
      />
    </Section>
  );
}
