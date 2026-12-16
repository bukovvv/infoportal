import { describe, expect, it } from 'vitest'
import type { KwTrain } from '@/api/types'
import { byRelation, byTable, dayCounts, kindLabel, matches, trainRows } from './kwTrains'

const t = (o: Partial<KwTrain>): KwTrain => ({
  number: '77551', kind: 'EZT', from: 'Poznań Główny', to: 'Leszno', dep: '05:00', arr: '06:00', stops: 10,
  days: 'codziennie', dayTypes: [0, 1, 2, 3, 4, 5, 6, 7], runs: 360, first: '2026-12-15', last: '2027-12-11', tables: ['330'], ...o,
})

describe('v2/admin/kwTrains', () => {
  const trains = [
    t({}),
    t({ number: '77550/1', from: 'Leszno', to: 'Poznań Główny', dayTypes: [1, 2, 3, 4, 5] }),
    t({ number: '77201', kind: 'SZYNOBUS/BUS', from: 'Poznań Główny', to: 'Wolsztyn', tables: ['332', '328'] }),
    t({ number: '79810/1', from: 'Poznań Główny', to: 'Czerwonak', tables: [], dayTypes: [] }),
  ]

  it('grupuje relacje bez względu na kierunek, Poznań Główny pierwszy', () => {
    const groups = byRelation(trains)
    expect(groups[0].title).toBe('Poznań Główny – Leszno')
    expect(groups[0].trains).toHaveLength(2)
    expect(groups.map((g) => g.title)).toContain('Poznań Główny – Wolsztyn')
  })

  it('grupuje tablice SRJ, pociąg w każdej swojej tablicy, bez tablicy na końcu', () => {
    const groups = byTable(trains, { 330: 'Wrocław Główny – Leszno – Poznań Główny' })
    expect(groups.map((g) => g.key)).toEqual(['328', '330', '332', 'bez'])
    expect(groups[1].title).toBe('Wrocław Główny – Leszno – Poznań Główny')
    expect(groups[0].title).toBe('Tablica 328')
  })

  it('liczy numery w zwykłe dni i podpisuje rodzaj pojazdu', () => {
    expect(dayCounts(trains)).toEqual({ wd: 3, sat: 2, sun: 2 })
    expect(kindLabel('SZYNOBUS/BUS')).toBe('szynobus + autobus')
  })

  it('szuka po stacji, tablicy i numerze pociągu', () => {
    const [rel] = byRelation(trains)
    expect(matches(rel, 'leszno')).toBe(true)
    expect(matches(rel, '330')).toBe(true)
    expect(matches(rel, '77551')).toBe(true) // także druga część numeru 77550/1
    expect(matches(rel, 'wolsztyn')).toBe(false)
  })

  it('łączy warianty tego samego pociągu w jeden wiersz', () => {
    const rows = trainRows([
      t({ number: '79808/9', dep: '07:24', kind: 'EZT', days: 'tylko 20.12', first: '2026-12-20' }),
      t({ number: '79808/9', dep: '07:24', kind: 'SZYNOBUS', days: 'do 13.03: codziennie', first: '2026-12-15', tables: ['390'] }),
      t({ number: '77551', dep: '05:00' }),
    ])
    expect(rows.map((r) => r.number)).toEqual(['77551', '79808/9'])
    expect(rows[1].variants).toEqual([{ kind: 'SZYNOBUS', days: 'do 13.03: codziennie' }, { kind: 'EZT', days: 'tylko 20.12' }])
    expect(rows[1].tables).toEqual(['330', '390'])
  })
})
