// Kontrakt z server/src/Api/*.php

export interface Route {
  id: string
  short: string
  long: string
  type: number
  color: string | null
  textColor: string | null
}

export interface Station {
  id: string
  name: string
  lat: number
  lon: number
  daily: number
  lines: string[]
  /** staje tu KW; false — stacja tylko POLREGIO (bez mapy) */
  kw?: boolean
}

export interface StationRef {
  id: string
  name: string
}

export type DelaySource = 'rt' | 'gps' | null

export interface BoardRow {
  key: string
  number: string
  /** KW, PR (POLREGIO) albo IC (PKP Intercity) */
  agency?: string
  route: Route | null
  isBus: boolean
  headsign: string
  origin: string
  destination: string
  via: string[]
  scheduled: string
  expected: string | null
  delay: number | null
  delaySource: DelaySource
  platform: string | null
  track: string | null
  cancelled: boolean
  skipped: boolean
  /** rodzaj pojazdu z rozkładu przewoźnika; brak danych, autobus, partnerzy — null */
  vehicleType?: VehicleType | null
}

export interface Board {
  station: StationRef
  mode: 'dep' | 'arr'
  generatedAt: string
  rows: BoardRow[]
}

export interface Leg {
  key: string
  number: string
  /** przewoźnik: KW, PR (POLREGIO) albo IC (PKP Intercity); brak w podróżach zapisanych przed dodaniem pola = KW */
  agency?: string
  route: Route | null
  isBus: boolean
  headsign: string
  from: StationRef
  to: StationRef
  departure: string
  arrival: string
  expectedDeparture: string | null
  expectedArrival: string | null
  departureDelay: number | null
  arrivalDelay: number | null
  platform: string | null
  track: string | null
  arrivalPlatform: string | null
  stopsBetween: number
  /** stacje pośrednie (bez początkowej i końcowej); brak w podróżach zapisanych przed dodaniem pola */
  stops?: LegStop[]
  /** spodziewany pojazd (vagonWEB); brak danych lub autobus — null */
  vehicle?: VehicleInfo | null
  /** rodzaj pojazdu z rozkładu przewoźnika; brak w starszych zapisanych podróżach */
  vehicleType?: VehicleType | null
  /** POLREGIO na odcinku wspólnym z KW — bilety KW honorowane (PKP Intercity — nigdy); brak w starszych zapisanych podróżach */
  kwTickets?: boolean
  /** długość odcinka w km */
  distanceKm?: number
}

export interface LegStop {
  id: string
  name: string
  departure: string
  expectedDeparture: string | null
  delay: number | null
  skipped: boolean
  requestOnly: boolean
}

export interface Connection {
  departure: string
  arrival: string
  durationMinutes: number
  transfers: number
  /** kilometry po torach z rozkładu; brak w starszych zapisanych podróżach */
  distanceKm?: number
  /** w połączeniu jest autobus zastępczy — odległość przybliżona */
  distanceApprox?: boolean
  waits: number[]
  via: StationRef[]
  legs: Leg[]
}

export interface ConnectionsResult {
  from: StationRef
  to: StationRef
  date: string
  time: string
  /** godzina oznacza przyjazd (wyniki: najpóźniejsze odjazdy z przyjazdem do tej godziny) */
  arriveBy: boolean
  connections: Connection[]
}

export interface TripStop {
  seq: number
  station: StationRef & { lat: number | null; lon: number | null }
  arrival: string | null
  departure: string | null
  expectedArrival: string | null
  expectedDeparture: string | null
  arrivalDelay: number | null
  departureDelay: number | null
  platform: string | null
  track: string | null
  skipped: boolean
  requestOnly: boolean
  /** km od pierwszej pokazanej stacji (z rozkładu); autobus zastępczy — null */
  km?: number | null
}

export interface LiveTrain {
  key: string | null
  tripId: string | null
  serviceDate: string | null
  number: string
  /** KW, PR albo IC; null — niedopasowana pozycja GPS */
  agency?: string | null
  route: Pick<Route, 'id' | 'short' | 'color' | 'textColor'> | null
  isBus: boolean
  headsign: string | null
  origin: string | null
  destination: string | null
  lat: number
  lon: number
  bearing: number | null
  speed: number | null
  source: 'gps' | 'est'
  gpsProvider: string | null
  observedAt: string | null
  delay: number | null
  delaySource: DelaySource
  dwelling: boolean
  prev: { seq: number; name: string } | null
  next: { seq: number; name: string; expected: string | null; platform: string | null } | null
  progress: number
}

export interface Trip {
  key: string
  tripId: string
  serviceDate: string
  agency?: string
  /** kurs POLREGIO / PKP Intercity jedzie dalej poza Wielkopolskę (origin/destination to prawdziwe końce, stops — tylko tutejsze) */
  trimmed?: boolean
  /** długość kursu w km (pokazany odcinek) */
  distanceKm?: number | null
  number: string
  numbers: string[]
  name: string | null
  category: string | null
  isBus: boolean
  headsign: string
  route: Route | null
  origin: string
  destination: string
  stops: TripStop[]
  shape: [number, number][]
  realtime: { source: DelaySource; delay: number | null; cancelled: boolean }
  position: LiveTrain | null
  otherLegs: { key: string; number: string; isBus: boolean; from: string; to: string }[]
  notices: number[]
  /** ostatnio zaobserwowany skład (vagonWEB); brak danych lub autobus — null */
  vehicle?: VehicleInfo | null
  /** rodzaj pojazdu z rozkładu przewoźnika (KW); brak danych, autobus, partnerzy — null */
  vehicleType?: VehicleType | null
}

/**
 * Rodzaj pojazdu w danym dniu z rozkładu Kolei Wielkopolskich: emu — elektryczny zespół trakcyjny, dmu — szynobus,
 * steam — parowóz (Wolsztyn), diesel — lokomotywa spalinowa. Udogodnienia: null — przewoźnik nie podaje.
 */
export interface VehicleType {
  kind: 'emu' | 'dmu' | 'steam' | 'diesel'
  wheelchair: boolean | null
  bikes: boolean | null
}

/** Pociąg znaleziony po numerze (GET /trains?q=…): bieżący albo najbliższy kurs. */
export interface TrainMatch {
  key: string
  number: string
  agency?: string
  exact: boolean
  route: Route | null
  origin: string
  destination: string
  departure: string
  arrival: string
  running: boolean
}

export interface VehicleInfo {
  /** dzień obserwacji RRRR-MM-DD; null — przypisanie ręczne */
  date: string | null
  section: string | null
  /** zestawienie na vagonWEB; null — przypisanie ręczne */
  url: string | null
  vehicles: {
    series: string
    name: string | null
    image: string | null
    width: number | null
    height: number | null
    seats: number | null
    /** nazwy piktogramów vagonWEB, np. klima, wifi, kolo */
    features: string[]
  }[]
  alsoSeen: string[]
}

export interface SourceState {
  ok: boolean
  error: string | null
  [key: string]: unknown
}

export interface Live {
  generatedAt: string | null
  ageSeconds: number | null
  sources?: { gps: SourceState & { provider: string | null; count: number }; rt: SourceState & { count: number; feedTime: string | null } }
  trains: LiveTrain[]
}

export interface Status {
  level: 'ok' | 'degraded' | 'down'
  generatedAt: string
  timetable: {
    ok: boolean
    validFrom?: string
    validUntil?: string
    daysLeft?: number
    importedAt?: string
    trips?: number
    stations?: number
    attribution?: string[]
  }
  live: {
    ok: boolean
    generatedAt: string | null
    ageSeconds: number | null
    trains: number
    gpsTrains: number
    rtTrains?: number
    gpsEnabled?: boolean
    gps: (SourceState & { provider: string | null; count: number }) | null
    rt: (SourceState & { count: number; feedTime: string | null }) | null
  }
  notices: { active: number; danger: number; warning: number }
  messages: { level: 'warning' | 'error'; text: string }[]
}

export type Severity = 'info' | 'warning' | 'danger'

export interface Notice {
  id: number
  title: string
  body: string
  line: string
  severity: Severity
  trains: string[]
  /** id stacji z rozkładu, przy których komunikat się pokazuje */
  stations: string[]
  /** id linii ze schematu połączeń (`utils/scheme.ts`) */
  lines: string[]
  startsAt: string | null
  endsAt: string | null
  active: boolean
  createdAt: string
  updatedAt: string
  /** 'plk' — szkic z utrudnień PKP PLK (serwer: Notices/PlkDisruptions), inaczej z panelu */
  source?: string | null
}

/** Punktualność pociągu z ostatnich dni (GET /punctuality) — opóźnienie na stacji końcowej, na czas = do 5 min. */
export interface Punctuality {
  number: string
  agency: string
  days: number
  /** na czas = opóźnienie do tylu minut (wybór pasażera, domyślnie 5) */
  threshold: number
  runs: number
  onTime: number
  late: number
  cancelled: number
  /** odsetek kursów na czas (odwołany = nie na czas); brak kursów — null */
  share: number | null
  avgDelay: number | null
  maxDelay: number | null
  /** ostatnie kursy od najstarszego; delay w minutach (przed czasem = 0), odwołany — null */
  recent: { date: string; delay: number | null; cancelled: boolean }[]
  /** od kiedy zbieramy dane (RRRR-MM-DD) */
  since: string | null
}

export interface AdminLogEntry {
  id: number
  at: string
  ip: string
  action: string
  noticeId: number | null
  detail: Record<string, unknown>
}

export interface AdminSecurity {
  twoFactor: boolean
  recoveryLeft: number
  since: number | null
}

/** Pociąg KW z rozkładu przewoźnika (panel 2.0 → „Pociągi”); ten sam numer bywa kilkoma wariantami (inne dni, godziny). */
export interface KwTrain {
  number: string
  /** rodzaj w zapisie KW: „EZT”, „SZYNOBUS”, „PAROWY”, „SPALINOWY”, „SZYNOBUS/BUS” */
  kind: string
  from: string
  to: string
  /** HH:MM */
  dep: string
  arr: string
  stops: number
  /** dni kursowania po polsku, np. „w dni robocze, oprócz 31.12” */
  days: string
  /** zwykłe rodzaje dni: 1–7 = pn–nd, 0 = święta (puste — tylko wybrane daty) */
  dayTypes: number[]
  runs: number
  first: string
  last: string
  /** numery tablic Sieciowego Rozkładu Jazdy */
  tables: string[]
  /** z rozkładu mkuran (ok. 30 dni naprzód): Os, OsP, Os/OsP; null — pociągu tam nie ma */
  category: string | null
  /** nazwa handlowa („Calisia”) albo linie PKM („PKM4/PKM2”) */
  name: string | null
  /** linie PKM w kolejności jazdy */
  lines: string[]
}

/** Wpisy do edytora vagonWEB dla jednego numeru; vw = ważność w zapisie słownym („kursuje w (1)-(5), nie kursuje 6.I.”), days = to samo po naszemu. */
export interface KwVagonweb {
  /** trasy: ta sama relacja, postoje i godziny co do minuty */
  routes: { from: string; to: string; dep: string; arr: string; stops: number; vw: string; days: string }[]
  /** zestawienia: rodzaj pojazdu w zapisie KW („EZT”, „SZYNOBUS/BUS”) */
  sets: { kind: string; vw: string; days: string }[]
}

export interface KwTrainsReport {
  builtAt: string | null
  period: { from: string; to: string } | null
  srj: { valid: string | null; updated: string | null; tables: Record<string, string> }
  trains: KwTrain[]
  /** numer pociągu (jak w trains) → wpisy do vagonWEB */
  vagonweb: Record<string, KwVagonweb>
}

export interface AdminSession {
  loggedIn: boolean
  /** hasło dobre, potrzebny kod z aplikacji */
  twoFactor?: boolean
  configured?: boolean
  username?: string
  csrf?: string
}
