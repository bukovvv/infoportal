<script setup lang="ts">
import { computed } from 'vue'
import type { KwTrain, KwVagonweb } from '@/api/types'
import { useUi } from '@/stores/ui'
import { kindLabel, vagonwebTrain } from './kwTrains'

// Pola do przepisania do edytora vagonWEB („Zestawienia pociągów”) w jego układzie: formularz „Pociąg”,
// potem trasy (+ Trasa) i zestawienia (+ Planowe), każde z ważnością w zapisie słownym.
const props = defineProps<{ trains: KwTrain[]; entry?: KwVagonweb }>()
const ui = useUi()

const train = computed(() => vagonwebTrain(props.trains))
const fields = computed(() => [
  { k: 'Kraj', v: 'PL', note: '' },
  { k: 'Przewoźnik', v: 'KW', note: '' },
  { k: 'Kategoria', v: train.value.category ?? 'Os', note: train.value.category ? '' : 'nie ma go w rozkładzie na najbliższy miesiąc, sprawdź' },
  { k: 'Numer', v: train.value.number, note: '' },
  { k: 'Nazwa', v: train.value.name, note: '' },
  { k: 'Tabela', v: train.value.tables, note: '' },
])
const sections = computed(() => [
  { title: 'Trasy', rows: (props.entry?.routes ?? []).map((r) => ({ what: `${r.from} ${r.dep} → ${r.to} ${r.arr} · ${r.stops} stacji`, vw: r.vw, days: r.days })) },
  { title: 'Zestawienia', rows: (props.entry?.sets ?? []).map((s) => ({ what: s.kind ? kindLabel(s.kind) : 'rodzaj nieznany', vw: s.vw, days: s.days })) },
])

async function copy(text: string) {
  try {
    await navigator.clipboard.writeText(text)
    ui.notify(`Skopiowano: ${text}`)
  } catch {
    ui.notify('Nie udało się skopiować. Zaznacz tekst ręcznie.')
  }
}
</script>

<template>
  <div class="vw">
    <p class="vw-tyt">Do vagonWEB: pociąg</p>
    <dl class="vw-lista">
      <div v-for="f in fields" :key="f.k" class="vw-pole">
        <dt class="dr">{{ f.k }}</dt>
        <dd class="min-w-0">
          <span class="vw-txt">{{ f.v || '–' }}</span>
          <small v-if="f.note" class="dr">{{ f.note }}</small>
        </dd>
        <v-btn v-if="f.v" icon="content_copy" size="small" variant="text" :aria-label="`Kopiuj: ${f.k}`" @click="copy(f.v)" />
      </div>
    </dl>
    <template v-for="s in sections" :key="s.title">
      <p class="vw-tyt">{{ s.title }}: ważność</p>
      <ul class="vw-lista">
        <li v-for="(r, i) in s.rows" :key="i" class="vw-pole vw-wazn">
          <div class="min-w-0">
            <span class="dr vw-co">{{ r.what }}</span>
            <span class="vw-txt">{{ r.vw }}</span>
            <small class="dr">{{ r.days }}</small>
          </div>
          <v-btn icon="content_copy" size="small" variant="text" :aria-label="`Kopiuj ważność: ${r.what}`" @click="copy(r.vw)" />
        </li>
      </ul>
    </template>
  </div>
</template>

<style scoped>
.vw { display: flex; flex-direction: column; gap: 6px; padding: 12px; margin-top: 6px; border-radius: var(--r-m); background: var(--plyta); }
.vw-tyt { font-size: 13px; font-weight: 700; margin-top: 4px; }
.vw-lista { display: flex; flex-direction: column; margin: 0; padding: 0; list-style: none; }
.vw-pole { display: grid; grid-template-columns: 96px minmax(0, 1fr) auto; gap: 0 10px; align-items: center; min-height: 40px; }
.vw-wazn { grid-template-columns: minmax(0, 1fr) auto; padding: 4px 0; }
.vw-pole + .vw-pole { border-top: 1px solid var(--kreska); }
.vw-pole dt { font-size: 13px; }
.vw-pole dd { margin: 0; display: flex; flex-direction: column; }
.vw-wazn > div { display: flex; flex-direction: column; }
.vw-txt { font-weight: 600; overflow-wrap: anywhere; user-select: all; }
.vw-co, small { font-size: 12px; }
</style>
