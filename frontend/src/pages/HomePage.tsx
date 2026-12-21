import { ProsePage } from './ProsePage';

/** Platzhalter bis Phase 4: noch keine Zahlen, der Sammler läuft erst an. */
export function HomePage() {
  return (
    <ProsePage title="Singoldtakt">
      <p className="text-lg">
        Welche Züge ab Schwabmünchen sind verlässlich, welche nicht? Hier entsteht ein Pendlerportal auf Basis offener Daten
        der Deutschen Bahn.
      </p>
      <p>Die Seite ist im Aufbau. Bis genug Daten gesammelt sind, gibt es hier noch keine Zahlen.</p>
    </ProsePage>
  );
}
