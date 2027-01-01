# Design

Grundlage ist der Referenz-Entwurf in `docs/design/` (HTML und Bildschirmfoto, Stand 21.12.2026) mit den Tokens von
Singoldstrom. Umgesetzt in `frontend/src/styles/app.css` (Tokens) und `frontend/src/components/home/` (Abschnitte).

## Farben

| Rolle                              | Hell      | Dunkel    | Token          |
|------------------------------------|-----------|-----------|----------------|
| Kopffläche, dunkle Karte           | `#1B2A5E` | `#070E26` | `hero`         |
| Akzent auf Dunkelblau, Zahlenband  | `#ABC950` | `#ABC950` | `sun`          |
| Problemwerte                       | `#C93A32` | `#F0716A` | `problem`      |
| Seitenhintergrund                  | `#F4F6FA` | `#0B1330` | `page`         |
| Text                               | `#121A33` | `#E8ECF7` | `text`         |
| Text gedämpft                      | `#4A5570` | `#A9B3CF` | `muted`        |
| Text gedämpft auf Dunkelblau       | `#C2CBE6` | `#A9B3CF` | `hero-muted`   |
| Balken (normal)                    | `#1B2A5E` | `#8FA2E0` | `bar`          |
| Balkenhintergrund                  | `#E9EDF5` | `#1D2A57` | `track`        |
| Trennlinien                        | `#DCE1EC` | `#2A3A70` | `line`         |

Der Dunkelmodus war im Entwurf nicht gezeichnet; er übernimmt die dunklen Tokens von Singoldstrom. Balken werden im
Dunkeln hell (`bar`), damit sie sich vom Hintergrund abheben; das Zahlenband bleibt grün.

## Schriften

Selbst gehostet über `@fontsource` (nur Latin), keine Anfragen an Dritte:

- Überschriften: Prompt 700
- Text: Nunito Sans 400, 600, 700
- Uhrzeiten und Zahlen: Nunito Sans mit gleich breiten Ziffern (`font-figures tabular-nums`), damit Uhrzeiten und
  Prozente untereinanderstehen. Der Entwurf sah JetBrains Mono vor; sie wurde am 21.12.2026 auf Wunsch ersetzt.

Ersatzschriften mit `size-adjust` verhindern Sprünge beim Nachladen (`app.css`).

## Aufbau der Startseite

1. Kopf nach Tageszeit (Morgens 5–10, Mittags 10–16, Abends 16–22, Nachts ab 22 Uhr), die aktuelle vorgewählt
2. Zahlenband: Problemquote, Ausfälle, RE gegen BRB nach Augsburg, Zahl der Fahrten
3. Abfahrtstafel „Heute … ab Gleis“ mit Live-Status und Jahresquote des erkannten Zugs
4. Rangliste der Unzuverlässigen, Filter Alle, Nach Augsburg, Ins Allgäu
5. BRB gegen RE je Richtung
6. Der schlechteste Zug nach Wochentag, daneben der Monatsverlauf
7. Tagesverlauf nach Stunde
8. Footer: wie gezählt wird, Quellen, wer das macht, Impressum und Datenschutz

## Schwellen

Alle in `frontend/src/home/thresholds.ts`.

| Rot ab | Wo |
|--------|----|
| 33 %   | Rangliste, Abfahrtstafel |
| 60 %   | Zug nach Wochentag |
| 20 %   | Monatsverlauf |
| 18 %   | Tagesverlauf |

Freche Zeilen im Kopf und im Vergleich erscheinen nur, wenn die Zahl sie trägt, sonst eine neutrale Fassung:

| Zeile | Bedingung |
|-------|-----------|
| „Der Siebener … kommt. Nur selten um sieben.“, „Nimm den Kaffee mit“ | schlechtester Morgenzug ab 50 % |
| „Jetzt fahren. Besser wird’s heute nicht.“ | beste Mittagsstunde höchstens halb so viel wie der Tag |
| „… ist ein Münzwurf.“ / „… ist meistens zu spät.“ | 45–55 % / über 55 % |
| „Die BRB davor … ist die sichere Wahl“ | Zug bis eine Stunde davor, gleiche Richtung, höchstens ein Drittel der Quote |
| „Nach elf wird’s Glückssache.“, „Immerhin kommen sie.“ | beide Nachtzüge ab 40 %; beide unter 2 % Ausfall |
| „Der RE bringt die Verspätung aus dem Allgäu mit.“ | RE nach Augsburg mindestens doppelt so oft Ärger wie BRB, nach Süden höchstens 1,5-mal |
| „Wer die Wahl hat, nimmt die BRB.“ | BRB nach Augsburg höchstens halb so oft Ärger |
| „Das ist die gute Nachricht.“ | unter 2 % Ausfälle |

Spitznamen nach der Abfahrt: zur vollen Stunde „der Siebener“, bis zehn nach „der Neun-Uhr-Zug“.

## Bedienung und Barrierefreiheit

- Umschalter für Tageszeit und Richtung sind Knöpfe mit `aria-pressed`, per Tastatur erreichbar, mindestens 44 px hoch.
- Balken sind dekorativ (`aria-hidden`), der Wert steht daneben als Text; Säulendiagramme haben eine Liste der Werte
  für Screenreader.
- Fokus sichtbar über `:focus-visible`, „Zum Inhalt springen“ als erster Link.
- Auf schmalen Bildschirmen steht die Zugart in der Tafel beim Ziel, statt des Balkens nur die Zahl.
- Umschalter stehen in der URL (`?tageszeit=abends`, `?richtung=sued`, auf `/anschluss` `?umstieg=…&richtung=rueck`),
  damit eine Ansicht teilbar ist und ein Neuladen übersteht (`frontend/src/lib/useQueryParam.ts`). Der Standardwert
  steht nicht in der URL.
- Die Stunden einer Tageszeit stehen als Tooltip am Knopf, nicht als Zeile über der Zahl.
- Keine Versalien, keine Zeilen über Überschriften, keine Trennpunkte zwischen Wörtern. Ein Punkt oder Rahmen nur für
  die Ausnahme (Sammler veraltet), nicht für den Normalfall.
- Links in Tafel und Rangliste sind unterstrichen; in der Rangliste ist die ganze Zeile klickbar.

## Ladeverhalten

Der Server lädt die vier Antworten, die der Kopf braucht, per `<link rel="preload">` parallel zum JavaScript
(`FrontendController::HOME_PRELOADS`). Die Seite erscheint erst, wenn sie da sind, der Kopf zuerst und der Rest einen
Frame später; so springt nichts (CLS 0) und das größte Element hängt nicht an Schriften und Anfragen weiter unten.
Diagramme sind reines CSS, ohne Diagrammbibliothek.
