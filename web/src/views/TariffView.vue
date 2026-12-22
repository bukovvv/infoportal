<script setup lang="ts">
import { computed, ref } from 'vue'
import { formatPrice } from '@/utils/btkTariff'
import { WLKP_DISCOUNTS, WLKP_SINGLE, WLKP_TARIFF_FROM } from '@/utils/wlkpTariff'

const discount = ref<(typeof WLKP_DISCOUNTS)[number]>(49)
const rows = computed(() => WLKP_SINGLE.map(([km, normal, ...reduced], i) => ({
  range: i ? `${WLKP_SINGLE[i - 1][0] + 1}–${km} km` : `do ${km} km`,
  normal: formatPrice(normal),
  reduced: formatPrice(reduced[WLKP_DISCOUNTS.indexOf(discount.value)]),
})))
</script>

<template>
  <div class="page-narrow">
    <header class="intro">
      <h1 class="text-headline-small">Taryfa Wielkopolska</h1>
      <p class="text-body-large muted">Bilety jednorazowe Kolei Wielkopolskich. Ceny obowiązują od {{ WLKP_TARIFF_FROM }} r.</p>
    </header>

    <v-card color="surface-container-low">
      <v-card-text>
        <p class="text-label-large mb-1">Ulga</p>
        <v-chip-group v-model="discount" mandatory selected-class="chip-on" column aria-label="Ulga" class="mb-2">
          <v-chip v-for="d in WLKP_DISCOUNTS" :key="d" :value="d" variant="outlined" filter>{{ d }}%</v-chip>
        </v-chip-group>
        <v-table class="prices" density="compact">
          <thead>
            <tr>
              <th scope="col">Odległość</th>
              <th scope="col" class="num">Normalny</th>
              <th scope="col" class="num">Ulga {{ discount }}%</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="r in rows" :key="r.range">
              <th scope="row" class="tnum">{{ r.range }}</th>
              <td class="num tnum">{{ r.normal }}</td>
              <td class="num tnum">{{ r.reduced }}</td>
            </tr>
          </tbody>
        </v-table>
      </v-card-text>
    </v-card>

    <p class="text-body-small muted mt-4">
      Ceny brutto za przejazd w jedną stronę, klasa 2 pociągów osobowych. Obowiązuje także ulga ustawowa 100%.
      Serwis nieoficjalny, wiążący jest cennik Kolei Wielkopolskich.
    </p>
  </div>
</template>

<style scoped>
.intro { display: grid; gap: 4px; padding: 8px 0 20px; }
:deep(.chip-on) { background: rgb(var(--v-theme-secondary-container)); color: rgb(var(--v-theme-on-secondary-container)); border-color: transparent; }
.prices { background: transparent; }
.prices th, .prices td { white-space: nowrap; }
.prices .num { text-align: right; }
.prices tbody th { font-weight: 600; text-align: left; }
@media (max-width: 839px) { .prices :is(th, td) { padding: 0 8px !important; } }
</style>
