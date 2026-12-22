import { expect, it } from 'vitest'
import { WLKP_DISCOUNTS, WLKP_SINGLE } from './wlkpTariff'

it('Taryfa Wielkopolska: przepisane ceny ulgowe zgadzają się z ceną normalną, progi i ceny rosną', () => {
  expect(WLKP_SINGLE).toHaveLength(26)
  WLKP_SINGLE.forEach(([km, normal, ...reduced], i) => {
    expect(reduced).toHaveLength(WLKP_DISCOUNTS.length)
    WLKP_DISCOUNTS.forEach((d, j) => expect(Math.abs(reduced[j] - normal * (1 - d / 100)), `do ${km} km, ulga ${d}%`).toBeLessThan(1))
    if (i) {
      expect(km).toBeGreaterThan(WLKP_SINGLE[i - 1][0])
      expect(normal).toBeGreaterThan(WLKP_SINGLE[i - 1][1])
    }
  })
})
