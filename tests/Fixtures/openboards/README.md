# Fixtures der OpenBoards-Schnittstelle

`synthetic-*.json` sind **selbst gebaute Beispiele**, keine echten Antworten. Aufbau und Feldnamen folgen der
Spezifikation `docs/OpenBoards-1.0.3.json`; Fahrt-IDs, Zugnummern, Bahnhofsnummern und Zeiten sind erfunden. Sie
testen nur, dass der Parser das spezifizierte Format liest.

Echte, gekürzte Antworten kommen mit dem ersten Abruf dazu (`make samples`) und heißen `real-*.json`. Weichen sie vom
Beispiel ab, gilt die echte Antwort, und der Parser wird angepasst.
