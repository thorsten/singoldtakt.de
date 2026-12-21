# Fixtures der Timetables-Schnittstelle

`synthetic-*.xml` sind **selbst gebaute Beispiele**, keine echten Antworten. Aufbau und Feldnamen stammen aus der
Dokumentation der Schnittstelle und dem Starter-Code; Zugnummern, Halt-IDs und Zeiten sind erfunden. Sie testen nur,
dass der Parser das dokumentierte Format liest.

Echte, gekürzte Antworten kommen mit dem ersten Abruf dazu (`bin/console app:timetable:fetch-samples`) und heißen
`real-*.xml`. Weichen sie vom Beispiel ab, gilt die echte Antwort, und der Parser wird angepasst.
