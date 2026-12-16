import type { KwTrain } from '@/api/types'
import { normalize, splitNumbers } from '@/utils/format'

/** Grupa na stronie „Pociągi”: relacja (para stacji końcowych, ends) albo tablica SRJ (ends = null). */
export interface TrainGroup {
  key: string
  title: string
  ends: [string, string] | null
  trains: KwTrain[]
  tables: string[]
}

const KINDS: Record<string, string> = { EZT: 'EZT', SZYNOBUS: 'szynobus', PAROWY: 'parowóz', SPALINOWY: 'lok. spalinowa', BUS: 'autobus' }
/** „SZYNOBUS/BUS” → „szynobus + autobus” */
export const kindLabel = (raw: string) => raw.split('/').map((w) => KINDS[w.trim()] ?? w.trim().toLowerCase()).join(' + ')

const numbersOf = (g: TrainGroup) => new Set(g.trains.map((t) => t.number)).size

function grouped(list: TrainGroup[]) {
  for (const g of list) g.tables = [...new Set(g.trains.flatMap((t) => t.tables))].sort((a, b) => a.localeCompare(b, 'pl', { numeric: true }))
  return list
}

/** Relacje bez względu na kierunek; pierwsza stacja to ta, która częściej jest końcem kursów (Poznań Główny przed Lesznem). */
export function byRelation(trains: KwTrain[]): TrainGroup[] {
  const score = new Map<string, number>()
  for (const t of trains) for (const s of [t.from, t.to]) score.set(s, (score.get(s) ?? 0) + 1)
  const groups = new Map<string, TrainGroup>()
  for (const t of trains) {
    const ends = [t.from, t.to].sort((a, b) => (score.get(b) ?? 0) - (score.get(a) ?? 0) || a.localeCompare(b, 'pl')) as [string, string]
    const key = ends.join('|')
    if (!groups.has(key)) groups.set(key, { key, title: ends.join(' – '), ends, trains: [], tables: [] })
    groups.get(key)!.trains.push(t)
  }
  return grouped([...groups.values()]).sort((a, b) => numbersOf(b) - numbersOf(a) || a.title.localeCompare(b.title, 'pl'))
}

/** Tablice SRJ; pociąg z kilku tablic jest w każdej z nich, pociągi bez tablicy na końcu („bez”). */
export function byTable(trains: KwTrain[], names: Record<string, string>): TrainGroup[] {
  const groups = new Map<string, TrainGroup>()
  for (const t of trains) {
    for (const nr of t.tables.length ? t.tables : ['bez']) {
      if (!groups.has(nr)) groups.set(nr, { key: nr, title: nr === 'bez' ? 'Bez tablicy SRJ' : names[nr] ?? `Tablica ${nr}`, ends: null, trains: [], tables: [] })
      groups.get(nr)!.trains.push(t)
    }
  }
  return grouped([...groups.values()]).sort((a, b) => (a.key === 'bez' ? 1 : b.key === 'bez' ? -1 : a.key.localeCompare(b.key, 'pl', { numeric: true })))
}

/** Ile numerów zwykle jeździ w środę, sobotę i niedzielę (pociągi tylko w wybrane daty pomijamy). */
export function dayCounts(trains: KwTrain[]) {
  const on = (day: number) => new Set(trains.filter((t) => t.dayTypes.includes(day)).map((t) => t.number)).size
  return { wd: on(3), sat: on(6), sun: on(7) }
}

/** Wyszukiwanie: nazwa relacji lub tablicy, numer tablicy, numer pociągu (także druga część „77550/1”). */
export function matches(g: TrainGroup, query: string) {
  const q = normalize(query)
  if (!q) return true
  if (normalize(`${g.title} ${g.tables.join(' ')} ${g.ends ? '' : g.key}`).includes(q)) return true
  return /^\d{3,}$/.test(q) && g.trains.some((t) => splitNumbers(t.number).some((n) => n.startsWith(q)))
}

/** Wiersz listy: ten sam numer, godziny i relacja; warianty różnią się rodzajem pojazdu albo dniami kursowania. */
export interface TrainRow {
  key: string
  number: string
  dep: string
  arr: string
  from: string
  to: string
  tables: string[]
  variants: { kind: string; days: string }[]
}

export function trainRows(trains: KwTrain[]): TrainRow[] {
  const rows = new Map<string, TrainRow>()
  for (const t of [...trains].sort((a, b) => a.first.localeCompare(b.first))) {
    const key = [t.number, t.dep, t.arr, t.from, t.to].join('|')
    if (!rows.has(key)) rows.set(key, { key, number: t.number, dep: t.dep, arr: t.arr, from: t.from, to: t.to, tables: [], variants: [] })
    const row = rows.get(key)!
    row.tables = [...new Set([...row.tables, ...t.tables])].sort((a, b) => a.localeCompare(b, 'pl', { numeric: true }))
    row.variants.push({ kind: t.kind, days: t.days })
  }
  return [...rows.values()].sort((a, b) => a.dep.localeCompare(b.dep) || a.number.localeCompare(b.number))
}

/** Pola formularza „Pociąg” w edytorze vagonWEB dla wszystkich wariantów jednego numeru. */
export function vagonwebTrain(trains: KwTrain[]) {
  const sort = (a: string, b: string) => a.localeCompare(b, 'pl', { numeric: true })
  const category = trains.find((t) => t.category)?.category ?? null
  return {
    number: splitNumbers(trains[0]?.number ?? '').join('/'),
    category,
    name: trains.find((t) => t.name)?.name ?? '',
    // jak w vagonWEB: najpierw tablice SRJ („PL-300”), potem linie przewoźnika („KW-PKM2”)
    tables: [
      ...[...new Set(trains.flatMap((t) => t.tables))].sort(sort).map((t) => `PL-${t}`),
      ...[...new Set(trains.flatMap((t) => t.lines))].sort(sort).map((l) => `KW-${l}`),
    ].join(', '),
  }
}
