import type { StationResponse } from '../api/types';
import { useApi } from '../api/useApi';
import { integer, monthsBetween } from '../lib/format';
import { ProsePage } from './ProsePage';

const DAY = new Intl.DateTimeFormat('de-DE', { day: 'numeric', month: 'long', year: 'numeric' });

function day(value: string | null): string {
  return value === null ? '?' : DAY.format(new Date(`${value}T12:00:00`));
}

/** Wie gezählt wird, woher die Daten kommen, wo sie Lücken haben (docs/PLAN.md 5, docs/DECISIONS.md) */
export function MethodologyPage() {
  const station = useApi<StationResponse<'month'>>('/api/station/months');

  return (
    <ProsePage title="Methodik">
      <p>
        Jede Zahl auf SingoldTakt lässt sich auf diese Regeln zurückführen. Gezählt wird jede Abfahrt am Bahnhof
        Schwabmünchen; bei Zügen, die hier enden, die Ankunft.
      </p>
      {station.status === 'ok' ? (
        <p>
          Ausgewertet sind derzeit <strong>{integer(station.data.total.trips)} Fahrten</strong> vom {day(station.data.period.from)} bis
          zum {day(station.data.period.until)}
          {monthsBetween(station.data.period.from, station.data.period.until) === null
            ? ''
            : `, also ${monthsBetween(station.data.period.from, station.data.period.until)} Monate`}
          .
        </p>
      ) : (
        // Platzhalter in Länge des echten Satzes, damit der Text darunter nicht springt
        <p className="invisible" aria-hidden="true">
          Ausgewertet sind derzeit <strong>00.000 Fahrten</strong> vom 3. November 2025 bis zum 30. November 2026, also 13 Monate.
        </p>
      )}
      <h2>Pünktlich, ausgefallen, Ärger</h2>
      <p>
        <strong>Pünktlich</strong> heißt weniger als sechs Minuten zu spät, so rechnet auch die Bahn. Verspätung ist die letzte
        bekannte Zeit minus der Planzeit in ganzen Minuten; Sekunden der Live-Daten werden abgeschnitten, 5:59 zählt also als
        fünf Minuten. <strong>Ausgefallen</strong> ist ein Zug, wenn Ankunft oder Abfahrt gestrichen wurden. <strong>Ärger</strong>{' '}
        hatte eine Fahrt, wenn sie ausgefallen oder mindestens sechs Minuten zu spät war; das ist die Quote, die die Seite zeigt.
      </p>
      <p>
        Die mittlere Verspätung rechnet nur mit Fahrten, die stattgefunden haben; zu früh abgefahrene Züge zählen mit negativem
        Wert.
      </p>

      <h2>Zugteile</h2>
      <p>
        Fährt ein Zug mit zwei Teilen, steht er in den Daten zweimal. Teile mit gleicher Planzeit, gleicher Zugart und gleichem
        Ziel sind eine Fahrt. Ihre Verspätung ist die größere der beiden, ausgefallen ist sie nur, wenn alle Teile ausfallen.
      </p>

      <h2>Ein Zug über die Zeit</h2>
      <p>
        Ein Zug ist eine feste Abfahrtszeit. Beim Fahrplanwechsel darf sie um höchstens fünf Minuten wandern, die Zugart bleibt
        gleich. Innerhalb davon erkennt SingoldTakt den Zug an seiner Nummer wieder, auch wenn er an manchen Tagen früher endet;
        hat er eine neue Nummer, muss das Ziel gleich sein. Die Nummer allein reicht nicht: Dieselbe Nummer fährt teils zu zwei
        Zeiten, und Nummern von Ersatzzügen werden wiederverwendet. Angezeigt werden Zeit und Ziel der letzten Fahrt.
      </p>

      <h2>Richtungen</h2>
      <p>
        Züge mit dem Ziel Augsburg Hbf fahren nach Augsburg, alle anderen gelten als Richtung Süden, auch die, die in
        Schwabmünchen enden. Genannt werden Zugarten (RE, BRB), keine Betreiber.
      </p>

      <h2>Wann eine Quote erscheint</h2>
      <ul className="list-disc space-y-2 pl-6">
        <li>Die Quote eines Zugs erst ab 50 Fahrten, damit ein Zug mit drei Fahrten nicht mit 100 % oben steht.</li>
        <li>In der Rangliste nur Züge, die in den letzten 60 Tagen gefahren sind; alte Fahrpläne fallen so heraus.</li>
        <li>Im Tagesverlauf nur Stunden mit mindestens 30 Fahrten.</li>
        <li>Rot markiert sind Quoten ab 33 % bei einzelnen Zügen, ab 20 % im Monat und ab 18 % in einer Stunde.</li>
        <li>
          Die Überschriften im Kopf der Startseite sind Vorlagen: Die zugespitzte Fassung erscheint nur, wenn die Zahl auf
          derselben Seite sie trägt, sonst eine neutrale.
        </li>
      </ul>

      <h2>Umstieg nach München</h2>
      <p>
        Umgestiegen wird in Augsburg Hbf oder in Buchloe. Für den Umstieg nach München zählt der erste Nahverkehrszug ab
        dem Umstiegsbahnhof Richtung München, der planmäßig mindestens fünf Minuten nach der planmäßigen Ankunft fährt.
        Erreicht ist er, wenn er fährt und mindestens fünf Minuten nach der tatsächlichen Ankunft abfährt; sonst zählt
        der nächste Zug, der noch klappt, und die Wartezeit bis zu ihm. Der Rückweg zählt genauso, mit den Zügen, die in
        Schwabmünchen halten. Ausgewertet werden Umstiege, die mindestens eine Stunde zurückliegen. Nachtzüge zählen
        nicht zum Nahverkehr. Vor dem ersten eigenen Abruf eines Umstiegsbahnhofs stammen die Umstiege aus dem Archiv.
        Dort fehlt die Herkunft eines Zuges; als Zug aus München zählt einer, der vorher in München Hbf gehalten hat.
      </p>

      <h2>Wie viel Puffer</h2>
      <p>
        Auf der Seite eines Zugs steht, wie spät er in fünf, acht und neun von zehn Fahrten höchstens war. Gezählt werden
        nur Fahrten, die gefahren sind; zu früh zählt als null Minuten. Der Wert ist die Verspätung der Fahrt an dieser
        Stelle der Reihe, wenn man alle Fahrten nach Verspätung sortiert, also immer eine echte Fahrt (Nearest Rank).
        Ausfälle stehen als eigene Zahl daneben, weil ein ausgefallener Zug keine Verspätung hat. Die Werte erscheinen
        erst ab so vielen gefahrenen Fahrten, wie ein Zug für die Rangliste braucht.
      </p>

      <h2>Rückblick aufs Jahr</h2>
      <p>
        Der Rückblick zählt alle Fahrten eines Kalenderjahres nach denselben Regeln, unabhängig vom übrigen Zeitraum der
        Seite. Er erscheint, wenn das Jahr vorbei ist und der Dezember aus dem Archiv importiert ist, damit auch die Tage
        vor dem eigenen Sammler vollständig sind. Der schlimmste Tag ist der mit den meisten Fahrten mit Ärger, bei
        Gleichstand der mit mehr Ausfällen. Die Züge des Jahres zählen nur mit genug Fahrten im Jahr, so viele wie für
        die Rangliste. Tage ganz ohne Fahrten nennt der Rückblick als Lücke.
      </p>

      <h2>Woher die Daten kommen</h2>
      <p>
        <strong>Live:</strong> Alle fünf Minuten fragt der Server die Abfahrts- und Ankunftstafel von Schwabmünchen bei
        der Schnittstelle OpenBoards der Deutschen Bahn ab, jeweils drei Stunden zurück bis drei Stunden voraus, dazu
        den Nahverkehr in Augsburg Hbf und Buchloe. Quelle: DB InfraGO AG, OpenBoards. Eine eigene Lizenz nennt die DB
        InfraGO nicht; es gelten die Nutzungsbedingungen der Web-Bahnhofstafel. Eine Gewähr für Vollständigkeit
        und Richtigkeit übernimmt die DB InfraGO nicht.
      </p>
      <p>
        <strong>Rückblick:</strong> Das offene Archiv{' '}
        <a href="https://huggingface.co/datasets/piebro/deutsche-bahn-data">piebro/deutsche-bahn-data</a> (Deutsche Bahn, CC BY
        4.0) sammelt die Daten aller Bahnhöfe. Jeden Monat kommt der Vormonat dazu. Wo es zu einer Fahrt Live-Daten gibt, gelten
        diese; das Archiv füllt nur Lücken.
      </p>

      <h2>Bekannte Lücken</h2>
      <ul className="list-disc space-y-2 pl-6">
        <li>Für Schwabmünchen beginnt das Archiv am 3. November 2025.</li>
        <li>Der eigene Sammler läuft seit dem 21. Dezember 2026. Die Tage davor im Dezember fehlen, bis das Archiv sie Anfang Januar nachliefert.</li>
        <li>
          Vom 13. bis 15. Oktober 2026 führt das Archiv manche BRB-Fahrten doppelt, oft eine davon als ausgefallen. Sie zählen wie
          Zugteile: ausgefallen nur, wenn beide ausfallen.
        </li>
        <li>Fällt der Sammler aus, fehlen die Live-Daten dieser Zeit, bis das Archiv sie nachliefert.</li>
      </ul>
    </ProsePage>
  );
}
