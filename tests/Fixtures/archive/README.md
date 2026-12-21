# Fixtures des Archivs `piebro/deutsche-bahn-data`

`real-rows.json` sind **echte Zeilen** aus `bahn.duckdb` (Tabelle `smue`, Voranalyse 11/2025 bis 11/2026), mit
`scripts/archive_export.py` exportiert und auf neun Zeilen gekürzt. Sonst unverändert. Ausgewählt, weil sie je einen
Sonderfall zeigen:

- BRB 62793 am 03.11.2025: 8 Minuten zu spät, Winterzeit
- Bus 7627931 (SEV) am 23.11.2025
- RE 39544 am 02.09.2026: Zusatzhalt eines Ersatzzugs, Sommerzeit
- BRB 62768 am 02.11.2026: endet hier, Ankunft ausgefallen
- BRB 62781 am 02.11.2026: Abfahrt ausgefallen
- RE 57661 und RE 3287 am 04.11.2026, 21:04: zwei Zugteile einer Fahrt, einer ausgefallen
- BRB 62752 am 02.11.2026: endet hier
- BRB 98923 am 08.11.2026: Ersatzzug

Zeiten stehen wie im Archiv in Ortszeit ohne Zeitzone, die Bahnhofsnummer mit führender Null.
