<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useDisplay } from 'vuetify'
import { api } from '@/api/client'
import type { KwTrainsReport } from '@/api/types'
import { useAdmin } from '@/stores/admin'
import { plural } from '@/utils/format'
import KwTrainGroup from './KwTrainGroup.vue'
import { byRelation, byTable, dayCounts, matches } from './kwTrains'

// Pociągi KW na cały rok rozkładu (pomoc przy wpisywaniu pociągów na vagonWEB): relacje albo tablice SRJ z liczbą
// pociągów, a obok wybrana grupa z numerami, godzinami, dniami kursowania i tablicami. Widok i wybór w adresie.
const admin = useAdmin()
const route = useRoute()
const router = useRouter()
const { mdAndUp } = useDisplay()

const report = ref<KwTrainsReport | null>(null)
const error = ref<string | null>(null)
onMounted(() => {
  admin.call(() => api.admin.kwTrains()).then((r) => { report.value = r }).catch((e) => { error.value = (e as Error).message })
})

const VIEWS = [{ value: 'rel', label: 'Relacje' }, { value: 'srj', label: 'Tablice SRJ' }] as const
const view = computed(() => (route.query.widok === 'srj' ? 'srj' : 'rel'))
const setView = (v: string) => router.replace({ query: { widok: v === 'srj' ? 'srj' : undefined } })
const query = ref('')

const groups = computed(() => {
  const r = report.value
  if (!r) return []
  return view.value === 'srj' ? byTable(r.trains, r.srj.tables) : byRelation(r.trains)
})
const rows = computed(() => groups.value.filter((g) => matches(g, query.value ?? '')))

const selected = computed(() => groups.value.find((g) => g.key === route.query.g) ?? null)
// na komputerze bez wyboru pierwsza grupa z listy (adres zostaje bez ?g)
const shown = computed(() => selected.value ?? (mdAndUp.value ? rows.value[0] ?? null : null))
const pick = (key: string) => router.replace({ query: { ...route.query, g: key } })
const sheet = computed({
  get: () => !mdAndUp.value && !!selected.value,
  set: (open) => { if (!open) close() },
})
const close = () => router.replace({ query: { ...route.query, g: undefined } })

const dmy = (iso: string) => iso.split('-').reverse().join('.')
const summary = computed(() => {
  const r = report.value
  if (!r) return error.value ? 'Nie udało się wczytać' : 'Wczytujemy…'
  if (!r.period) return 'Brak rozkładu KW'
  const n = new Set(r.trains.map((t) => t.number)).size
  return `Rozkład KW ${dmy(r.period.from)} – ${dmy(r.period.to)} · ${n} ${plural(n, 'numer', 'numery', 'numerów')} pociągów`
})
const daysLine = (trains: Parameters<typeof dayCounts>[0]) => {
  const d = dayCounts(trains)
  return `śr ${d.wd} · sob ${d.sat} · nd ${d.sun}`
}
const count = (trains: { number: string }[]) => new Set(trains.map((t) => t.number)).size
</script>

<template>
  <header class="adm-gl">
    <div>
      <p class="dr">{{ summary }}</p>
      <h1>Pociągi KW</h1>
    </div>
  </header>

  <p v-if="report?.srj.valid" class="podp">
    Tablice Sieciowego Rozkładu Jazdy: {{ report.srj.valid }}, stan na {{ report.srj.updated }} (Portal Pasażera PKP PLK).
  </p>

  <div class="poc-adm">
    <div class="kol" style="gap: 12px">
      <v-text-field v-model="query" prepend-inner-icon="search" label="Szukaj stacji, numeru pociągu albo tablicy" clearable hide-details />
      <div class="aseg" role="group" aria-label="Grupowanie">
        <button v-for="v in VIEWS" :key="v.value" type="button" :aria-pressed="view === v.value" @click="setView(v.value)">{{ v.label }}</button>
      </div>
      <p v-if="error" class="plyta podp uwaga" role="alert">{{ error }}</p>
      <div v-else class="plyta lista-plyta">
        <template v-if="rows.length">
          <button v-for="g in rows" :key="g.key" type="button" class="grp-kw" :aria-current="shown?.key === g.key" @click="pick(g.key)">
            <span v-if="!g.ends" class="nr-tab-kw">{{ g.key === 'bez' ? '–' : g.key }}</span>
            <span class="min-w-0">
              <span class="t">{{ g.title }}</span>
              <span class="z">
                {{ daysLine(g.trains) }}
                <template v-if="g.ends && g.tables.length"> · tablice {{ g.tables.join(', ') }}</template>
              </span>
            </span>
            <span class="ile-kw"><b>{{ count(g.trains) }}</b><small>{{ plural(count(g.trains), 'pociąg', 'pociągi', 'pociągów') }}</small></span>
          </button>
        </template>
        <p v-else class="adm-pusto">{{ !report ? 'Wczytujemy…' : query ? 'Nic nie pasuje do wyszukiwania.' : report.builtAt ? 'Brak pociągów w rozkładzie KW.' : 'Serwer nie ma jeszcze wykazu: rozkład KW trafia na niego przy wdrożeniu (deploy.sh).' }}</p>
      </div>
    </div>

    <aside v-if="mdAndUp" class="plyta poc-adm-panel" aria-label="Wybrana grupa">
      <KwTrainGroup v-if="shown && report" :key="shown.key" :group="shown" :tables="report.srj.tables" />
      <p v-else class="adm-pusto">Wybierz relację albo tablicę z listy.</p>
    </aside>
  </div>

  <v-bottom-sheet v-model="sheet" scrollable>
    <div v-if="selected && report" class="arkusz-adm">
      <div class="wiersz rozsun">
        <span class="uchwyt-adm" aria-hidden="true" />
        <v-btn class="drugi-btn" icon="close" aria-label="Zamknij" @click="close" />
      </div>
      <KwTrainGroup :key="selected.key" :group="selected" :tables="report.srj.tables" />
    </div>
  </v-bottom-sheet>
</template>

<style scoped>
.poc-adm { display: grid; gap: 20px; align-items: start; }
@media (min-width: 960px) {
  .poc-adm { grid-template-columns: minmax(0, 1fr) minmax(0, 1.5fr); gap: 24px; }
  .poc-adm-panel { position: sticky; top: 88px; max-height: calc(100dvh - 110px); overflow: auto; padding: 24px; }
}
.grp-kw { display: grid; grid-template-columns: auto minmax(0, 1fr) auto; gap: 0 12px; align-items: center; width: 100%; padding: 12px; border-radius: var(--r-m); text-align: left; color: inherit; cursor: pointer; }
.grp-kw:hover, .grp-kw[aria-current='true'] { background: var(--papier); }
.grp-kw:not(:has(.nr-tab-kw)) { grid-template-columns: minmax(0, 1fr) auto; }
.grp-kw .t { display: block; font-size: 15px; font-weight: 700; line-height: 1.3; overflow-wrap: anywhere; }
.grp-kw .z { display: block; font-size: 13px; color: var(--tusz-2); margin-top: 2px; }
.nr-tab-kw { min-width: 48px; height: 32px; padding: 0 8px; border-radius: 16px; background: var(--plyta-2); font-weight: 700; font-size: 14px; display: inline-flex; align-items: center; justify-content: center; }
.grp-kw[aria-current='true'] .nr-tab-kw, .grp-kw:hover .nr-tab-kw { background: var(--plyta); }
.ile-kw { display: flex; flex-direction: column; align-items: flex-end; line-height: 1.1; }
.ile-kw b { font-size: 20px; font-variant-numeric: tabular-nums; }
.ile-kw small { font-size: 12px; color: var(--tusz-2); }
</style>
