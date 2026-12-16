<script setup lang="ts">
import { computed, ref } from 'vue'
import type { KwTrainsReport } from '@/api/types'
import { plural } from '@/utils/format'
import { dayCounts, kindLabel, trainRows, type TrainGroup, type TrainRow } from './kwTrains'
import VagonwebCard from './VagonwebCard.vue'

// Szczegóły grupy na stronie „Pociągi”: liczby i lista pociągów (w relacji osobno w każdą stronę);
// warianty tego samego pociągu (inny pojazd, inne dni) w jednym wierszu. Kliknięty wiersz rozwija pola do vagonWEB
// dla wszystkich tras tego numeru (z całego wykazu, także spoza grupy).
const props = defineProps<{ group: TrainGroup; report: KwTrainsReport }>()
const open = ref<string | null>(null)
const tables = computed(() => props.report.srj.tables)
const ofNumber = (number: string) => props.report.trains.filter((t) => t.number === number)

const sections = computed<{ title: string; rows: TrainRow[]; numbers: number }[]>(() => {
  const g = props.group
  const parts = g.ends ? [[`${g.ends[0]} → ${g.ends[1]}`, g.trains.filter((t) => t.from === g.ends![0])], [`${g.ends[1]} → ${g.ends[0]}`, g.trains.filter((t) => t.from !== g.ends![0])]] as const : [['', g.trains]] as const
  return parts.filter(([, list]) => list.length).map(([title, list]) => ({ title, rows: trainRows(list), numbers: new Set(list.map((t) => t.number)).size }))
})
const oneKind = (r: TrainRow) => new Set(r.variants.map((v) => v.kind)).size === 1
const numbers = computed(() => new Set(props.group.trains.map((t) => t.number)).size)
const days = computed(() => dayCounts(props.group.trains))
</script>

<template>
  <div class="grupa-kw">
    <div>
      <p class="dr">{{ group.ends ? 'Relacja' : group.key === 'bez' ? 'Pociągi spoza pobranych tablic' : `Tablica SRJ ${group.key}` }}</p>
      <h2>{{ group.title }}</h2>
    </div>
    <div class="liczby-kw">
      <div><b>{{ numbers }}</b><span class="dr">{{ plural(numbers, 'numer', 'numery', 'numerów') }}</span></div>
      <div><b>{{ days.wd }}</b><span class="dr">w środę</span></div>
      <div><b>{{ days.sat }}</b><span class="dr">w sobotę</span></div>
      <div><b>{{ days.sun }}</b><span class="dr">w niedzielę</span></div>
    </div>
    <p class="podp">Środa, sobota i niedziela: pociągi, które w takie dni zwykle jeżdżą (bez kursujących tylko w wybrane daty).</p>

    <section v-for="s in sections" :key="s.title" class="adm-sek">
      <div v-if="s.title" class="wiersz"><h3>{{ s.title }}</h3><span class="znacz" :title="`${s.numbers} ${plural(s.numbers, 'numer', 'numery', 'numerów')}`">{{ s.numbers }}</span></div>
      <ul class="poc-kw">
        <li v-for="t in s.rows" :key="t.key">
          <button type="button" class="poc-wiersz" :aria-expanded="open === t.key" @click="open = open === t.key ? null : t.key">
          <span class="nr-kw">
            <b>{{ t.number }}</b>
            <small v-if="oneKind(t) && t.variants[0].kind" class="dr">{{ kindLabel(t.variants[0].kind) }}</small>
          </span>
          <span class="min-w-0">
            <span class="godz-kw">{{ t.dep }} – {{ t.arr }}</span>
            <span v-if="!group.ends" class="dr"> · {{ t.from }} → {{ t.to }}</span>
            <span v-for="(v, i) in t.variants" :key="i" class="dni-kw"><template v-if="!oneKind(t)">{{ kindLabel(v.kind) }}: </template>{{ v.days }}</span>
          </span>
          <span class="tab-kw">
            <span v-for="nr in t.tables" :key="nr" class="znacz" :title="tables[nr]">{{ nr }}</span>
            <span v-if="!t.tables.length" class="dr">–</span>
          </span>
          </button>
          <VagonwebCard v-if="open === t.key" :trains="ofNumber(t.number)" :entry="report.vagonweb[t.number]" />
        </li>
      </ul>
    </section>
  </div>
</template>

<style scoped>
.grupa-kw { display: flex; flex-direction: column; gap: 16px; }
.grupa-kw h2 { font-size: 22px; line-height: 1.25; letter-spacing: -.02em; font-weight: 700; }
.grupa-kw h3 { font-size: 16px; font-weight: 700; flex: 1; min-width: 0; }
.liczby-kw { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 8px; }
.liczby-kw > div { display: flex; flex-direction: column; padding: 10px 12px; border-radius: var(--r-m); background: var(--papier); }
.liczby-kw b { font-size: 24px; font-weight: 700; font-variant-numeric: tabular-nums; line-height: 1.1; }
.liczby-kw span { font-size: 12px; }
.poc-kw { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; border-radius: var(--r-m); background: var(--papier); }
.poc-kw li { padding: 10px 12px; }
.poc-wiersz { display: grid; grid-template-columns: 96px minmax(0, 1fr) auto; gap: 4px 12px; align-items: start; width: 100%; text-align: left; color: inherit; cursor: pointer; }
.poc-kw li + li { border-top: 1px solid var(--kreska); }
.nr-kw { display: flex; flex-direction: column; }
.nr-kw b { font-variant-numeric: tabular-nums; }
.nr-kw small { font-size: 12px; }
.godz-kw { font-weight: 600; font-variant-numeric: tabular-nums; }
.dni-kw { display: block; font-size: 13px; color: var(--tusz-2); overflow-wrap: anywhere; }
.tab-kw { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: 4px; max-width: 130px; }
@media (max-width: 599px) {
  .liczby-kw { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .poc-wiersz { grid-template-columns: 76px minmax(0, 1fr); }
  .tab-kw { grid-column: 2; justify-content: flex-start; max-width: none; }
}
</style>
