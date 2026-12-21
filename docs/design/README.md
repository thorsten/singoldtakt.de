# Referenz-Entwurf der Startseite

Stand 21.12.2026. Vorlage für Phase 4 in `docs/PLAN.md`.

| Datei           | Inhalt                                                                          |
|-----------------|---------------------------------------------------------------------------------|
| `referenz.html` | Statische, eigenständige Fassung des Entwurfs. Im Browser öffnen, keine Abhängigkeiten, Schriften eingebettet. |
| `referenz.png`  | Bildschirmfoto derselben Seite bei 1280 px Breite, Kopf in der Fassung „Morgens“. |

Quelle des Entwurfs: https://claude.ai/artifact/SUvhnojXS6z2hctaod2xMW

## Was der Entwurf festlegt

- Seitenaufbau und Reihenfolge der Abschnitte
- Farben, Schriften, Abstände und Größenverhältnisse (alle Werte stehen als Inline-Styles im HTML)
- Tonfall der Überschriften

## Was er nicht festlegt

- **Zahlen:** Sie stammen aus der Voranalyse 11/2025 bis 11/2026 und kommen in der fertigen Seite aus der API.
  Das Stundendiagramm und die Mittagsfassung im Kopf beruhen nur auf 11/2026.
- **Spalte „Anzeige“** in der Abfahrtstafel: Beispielwerte, kein Live-Status.
- **Richtungsfilter** der Rangliste: im statischen HTML ohne Funktion.
- **Dunkelmodus:** nicht entworfen. Aus den Tokens von Singoldstrom ableiten.
- **Schmale Bildschirme:** Das Layout bricht um, ist aber nicht für das Telefon durchgestaltet.

## Farben

Aus den Tokens von Singoldstrom (`frontend/src/styles/app.css`).

| Rolle                         | Wert      |
|-------------------------------|-----------|
| Kopffläche, Balken, Linien    | `#1B2A5E` |
| Akzent auf Dunkelblau, Zahlenband | `#ABC950` |
| Problemwerte                  | `#C93A32` |
| Seitenhintergrund             | `#F4F6FA` |
| Text                          | `#121A33` |
| Text gedämpft                 | `#4A5570` |
| Text gedämpft auf Dunkelblau  | `#C2CBE6` |
| Balkenhintergrund             | `#E9EDF5` |
| Trennlinien                   | `#DCE1EC` |

Rot markiert in der Rangliste und der Abfahrtstafel Quoten ab 33 %, beim Wochentag ab 60 %, im
Monatsverlauf ab 20 % und im Tagesverlauf ab 18 %. Diese Schwellen sind Entwurfswerte und in Phase 4
zu bestätigen.

## Schriften

- Überschriften: Prompt 700
- Text: Nunito Sans 400, 600, 700
- Uhrzeiten und Zahlen: JetBrains Mono 500, 700

Alle drei stehen unter der SIL Open Font License und werden selbst gehostet.

## Kopf nach Tageszeit

| Tageszeit | Zeitraum      | Zahl | Überschrift                                             | Text |
|-----------|---------------|------|---------------------------------------------------------|------|
| Morgens   | 5 bis 10 Uhr  | 61 % | Der Siebener nach Augsburg kommt. Nur selten um sieben. | Der RE um 07:00 war in 13 Monaten an sechs von zehn Tagen zu spät, mittwochs an acht von zehn. Nimm den Kaffee mit, du hast Zeit. |
| Mittags   | 10 bis 16 Uhr | 1 %  | Jetzt fahren. Besser wird’s heute nicht.                | Zwischen 12 und 15 Uhr ging im November fast nichts schief. Wer kann, pendelt mittags. |
| Abends    | 16 bis 22 Uhr | 50 % | Der Neun-Uhr-Zug nach Augsburg ist ein Münzwurf.        | Der RE um 21:04 war übers Jahr bei jeder zweiten Fahrt zu spät oder ganz weg. Die BRB davor ist die sichere Wahl. |
| Nachts    | ab 22 Uhr     | 54 % | Nach elf wird’s Glückssache.                            | Der RE um 23:04 nach Augsburg hatte bei 54 % der Fahrten Ärger, der letzte Zug nach Memmingen um 23:53 bei 47 %. Immerhin kommen sie. |

In der fertigen Seite sind das Vorlagen mit Schwellen: Die freche Zeile erscheint nur, wenn die
aktuelle Zahl sie trägt, sonst eine neutrale Fassung (siehe Phase 4 im Plan).
