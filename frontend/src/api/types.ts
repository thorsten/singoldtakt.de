/** Antworten der JSON-API (src/Controller/Api). Quoten in Prozent mit einer Nachkommastelle, null ohne Fahrten. */

export type Direction = 'augsburg' | 'sued';
export type PeriodName = 'morning' | 'midday' | 'evening' | 'night';

export interface Period {
  from: string | null;
  until: string | null;
}

export interface Counts {
  trips: number;
  problems: number;
  canceled: number;
  problemRate: number | null;
  cancelRate: number | null;
  avgDelay: number | null;
}

export interface TrainInfo {
  id: number;
  time: string;
  type: string;
  destination: string | null;
  direction: Direction;
  lastSeen: string;
}

export interface RankedTrain extends Counts {
  train: TrainInfo;
}

export interface RankingResponse {
  period: Period;
  minTrips: number;
  trains: RankedTrain[];
}

export interface CompareResponse {
  period: Period;
  directions: Record<Direction, Array<Counts & { type: string }>>;
}

export interface StationResponse<K extends 'month' | 'hour'> {
  period: Period;
  total: Counts;
  rows: Array<Counts & Record<K, K extends 'hour' ? number : string>>;
}

export type BufferClass = 'punctual' | '6-10' | '11-15' | '16-30' | '31+' | 'canceled';

/** Verspätung der gefahrenen Fahrten (Nearest Rank, zu früh zählt als 0) und Anteil aller Fahrten je Klasse */
export interface DelayBuffer {
  running: number;
  canceled: number;
  minTrips: number;
  /** null unter der Mindestzahl gefahrener Fahrten */
  percentiles: { p50: number; p80: number; p90: number } | null;
  classes: Array<{ class: BufferClass; trips: number; rate: number | null }>;
}

export interface TrainResponse {
  period: Period;
  train: TrainInfo & { numbers: string[] };
  total: Counts;
  weekdays: Array<Counts & { weekday: number }>;
  months: Array<Counts & { month: string }>;
  buffer: DelayBuffer;
  recent: Array<{
    date: string;
    planned: string;
    delayMin: number;
    canceled: boolean;
    problem: boolean;
    parts: number;
    source: 'live' | 'archive';
  }>;
}

export interface Departure {
  time: string;
  planned: string;
  expected: string | null;
  delayMin: number | null;
  timeType: string | null;
  canceled: boolean;
  platform: string | null;
  platformChanged: string | null;
  type: string | null;
  number: string | null;
  line: string | null;
  destination: string | null;
  direction: Direction;
  history: (Counts & TrainInfo) | null;
}

export interface BoardResponse {
  generatedAt: string;
  minTrips: number;
  departures: Departure[];
}

export interface HeroResponse {
  period: Period;
  minTrips: number;
  current: PeriodName;
  periods: {
    morning: { from: number; until: number; train: RankedTrain | null; worstWeekday: (Counts & { weekday: number }) | null };
    midday: { from: number; until: number; hours: Array<Counts & { hour: number }>; bestHour: (Counts & { hour: number }) | null };
    evening: { from: number; until: number; train: RankedTrain | null; alternative: RankedTrain | null };
    night: { from: number; until: number; trains: RankedTrain[] };
  };
}

export interface MetaResponse {
  name: string;
  build: string | null;
  collector: { lastSuccess: string | null; stale: boolean; staleAfterMinutes: number };
}

export interface StatusResponse {
  generatedAt: string;
  collector: { lastSuccess: string | null; stale: boolean; staleAfterMinutes: number };
  gapMinutes: number;
  days: Array<{ date: string; requests: number; ok: number; failed: number }>;
  gaps: Array<{ from: string; until: string | null; minutes: number }>;
  archiveUntil: string | null;
  period: Period;
}

export interface ConnectionTrain {
  time: string;
  type: string | null;
  line: string | null;
  number: string | null;
  origin: string | null;
  destination: string | null;
}

export interface ConnectionRow {
  feeder: ConnectionTrain;
  arrival: string;
  connection: ConnectionTrain | null;
  days: number;
  reached: number;
  missed: number;
  feederCanceled: number;
  noConnection: number;
  reachedRate: number | null;
  avgWait: number | null;
}

export interface ConnectionHub {
  key: string;
  name: string;
  /** Tag des ersten eigenen Abrufs (Ortszeit), null ohne eigene Daten */
  liveSince: string | null;
  directions: { hin: ConnectionRow[]; rueck: ConnectionRow[] };
}

export interface ConnectionsResponse {
  from: string;
  until: string;
  changeMinutes: number;
  hubs: ConnectionHub[];
}

export interface ReviewPending {
  year: number;
  status: 'pending';
}

export interface ReviewReady {
  year: number;
  status: 'ready';
  period: Period;
  total: Counts;
  months: Array<Counts & { month: string }>;
  worstDay: (Counts & { date: string }) | null;
  /** Tage des Jahres ohne eine einzige Fahrt (Y-m-d) */
  gaps: string[];
  minTrips: number;
  trains: { best: RankedTrain | null; worst: RankedTrain | null };
  compare: CompareResponse['directions'];
}

export type ReviewResponse = ReviewPending | ReviewReady;
