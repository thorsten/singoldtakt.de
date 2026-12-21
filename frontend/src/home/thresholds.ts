/**
 * Schwellen der Startseite (docs/DESIGN.md). Rot markiert eine Quote ab diesem Wert; die frechen Zeilen im Kopf
 * erscheinen nur, wenn die Zahl sie trägt.
 */
export const RED = {
  /** Rangliste und Abfahrtstafel */
  train: 33,
  /** Zug nach Wochentag */
  weekday: 60,
  /** Bahnhof nach Monat */
  month: 20,
  /** Bahnhof nach Stunde */
  hour: 18,
};

export const HEADLINE = {
  /** Morgens: "kommt, nur selten pünktlich" ab dieser Quote, dazu der Kaffee */
  morningLate: 50,
  /** Abends: "Münzwurf" zwischen diesen Quoten, darüber "meistens zu spät" */
  coinFrom: 45,
  coinUntil: 55,
  /** Abends: die Alternative davor ist "die sichere Wahl", wenn sie höchstens ein Drittel der Quote hat */
  safeShare: 1 / 3,
  /** Mittags: "Besser wird’s heute nicht", wenn die beste Stunde höchstens die Hälfte des Tageswerts hat */
  middayShare: 1 / 2,
  /** Nachts: "Glückssache", wenn beide Züge mindestens diese Quote haben */
  nightLuck: 40,
  /** Nachts: "Immerhin kommen sie", wenn beide weniger Ausfälle haben */
  nightCancel: 2,
  /** Zahlenband: "die gute Nachricht", wenn weniger ausfällt */
  goodCancel: 2,
  /** Vergleich: "bringt die Verspätung aus dem Allgäu mit", wenn der RE nach Augsburg so viel öfter Ärger hat … */
  reFactorNorth: 2,
  /** … und nach Süden höchstens so viel öfter */
  reFactorSouth: 1.5,
};
