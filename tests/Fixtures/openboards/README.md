# Fixtures der OpenBoards-Schnittstelle

`synthetic-*.json` sind **selbst gebaute Beispiele**, keine echten Antworten. Aufbau und Feldnamen folgen der
Spezifikation `docs/OpenBoards-1.0.3.json`; Fahrt-IDs, Zugnummern, Bahnhofsnummern und Zeiten sind erfunden. Sie
testen nur, dass der Parser das spezifizierte Format liest.

`real-*.json` sind **echte Antworten** vom 21.12.2026, 19:13 Uhr (Fenster 18:13 bis 20:13 Uhr), gekürzt auf je drei
Züge und die Haltestellen, die sie nennen. Sonst unverändert. Weichen echte Antworten vom Beispiel ab, gilt die echte
Antwort, und der Parser wird angepasst.

`real-augsburg-*.json` sind **echte Antworten** für Augsburg Hbf (`8000013`) vom 21.12.2026, 22:51 Uhr (Fenster 21:51
bis 23:51 Uhr), abgefragt mit `--types=REGIONAL_TRAIN,INTER_REGIONAL_TRAIN,CITY_TRAIN --via=40`, gekürzt auf fünf bis
sechs Züge. `real-evening-*.json` sind die Antworten für Schwabmünchen aus derselben Minute, gekürzt auf die Züge, die
auch in Augsburg vorkommen.

`real-buchloe-*.json` sind **echte Antworten** für Buchloe (`8000057`) vom 22.12.2026, 06:30 Uhr (Fenster 05:30 bis
07:30 Uhr), abgefragt mit `--types=REGIONAL_TRAIN,INTER_REGIONAL_TRAIN,CITY_TRAIN --via=40`, gekürzt auf sechs Züge:
RE 57402 aus Schwabmünchen, RB 58119 und RE 78904 nach München, RE 78913 aus München, RB 62725 und RE 3381 Richtung
Schwabmünchen. Ungekürzt kamen 28 Abfahrten und 25 Ankünfte, alle `REGIONAL_TRAIN`.

