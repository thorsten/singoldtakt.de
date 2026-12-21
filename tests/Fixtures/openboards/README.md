# Fixtures der OpenBoards-Schnittstelle

`synthetic-*.json` sind **selbst gebaute Beispiele**, keine echten Antworten. Aufbau und Feldnamen folgen der
Spezifikation `docs/OpenBoards-1.0.3.json`; Fahrt-IDs, Zugnummern, Bahnhofsnummern und Zeiten sind erfunden. Sie
testen nur, dass der Parser das spezifizierte Format liest.

`real-*.json` sind **echte Antworten** vom 21.12.2026, 19:13 Uhr (Fenster 18:13 bis 20:13 Uhr), gekürzt auf je drei
Züge und die Haltestellen, die sie nennen. Sonst unverändert. Weichen echte Antworten vom Beispiel ab, gilt die echte
Antwort, und der Parser wird angepasst.
