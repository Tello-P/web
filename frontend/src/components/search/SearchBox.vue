<script lang="ts">
export interface SearchHit { id: string; text: string; detail?: string; to: string }
export interface SearchGroup { title: string; hits: SearchHit[] }
</script>

<script setup lang="ts">
import { computed, ref, useId, watch } from 'vue'
import { ComboboxAnchor, ComboboxContent, ComboboxGroup, ComboboxInput, ComboboxItem, ComboboxLabel, ComboboxRoot, ComboboxViewport } from 'reka-ui'
import IconSearch from '~icons/ph/magnifying-glass-bold'

/** Buscador de portada y de la 404. Quien lo usa trae los resultados. Aquí no salen notas. */
const { groups, loading = false } = defineProps<{ groups: SearchGroup[]; label: string; loading?: boolean; failed?: boolean }>()
const emit = defineEmits<{ select: [SearchHit]; submit: [string] }>()
const query = defineModel<string>('query', { default: '' })
const id = useId()
const active = ref(false)
// Reka resalta siempre la primera opción. Solo cuenta si se ha ido a ella con las flechas.
const navigated = ref(false)
watch(query, () => { navigated.value = false })
const text = computed(() => query.value.trim())
const open = computed({ get: () => active.value && text.value !== '', set: (v) => { active.value = v } })
const count = computed(() => groups.reduce((n, g) => n + g.hits.length, 0))
const status = computed(() => {
  if (!open.value) return ''
  if (loading) return 'Buscando…'
  return count.value ? `${count.value} ${count.value === 1 ? 'resultado' : 'resultados'}` : ''
})

function choose(hit: unknown) {
  if (!hit) return
  active.value = false
  emit('select', hit as SearchHit)
}
function submit() {
  if (!text.value) return
  active.value = false
  emit('submit', text.value)
}
/** Intro sin haber elegido nada es buscar, no abrir la primera sugerencia. */
function keydown(e: KeyboardEvent) {
  if (!(e.target instanceof HTMLInputElement)) return
  if (navigated.value) return
  // La primera ya está marcada por dentro: la primera flecha solo la enseña.
  const shows = e.key === 'ArrowDown' && open.value && count.value > 0
  if (e.key === 'ArrowDown' || e.key === 'ArrowUp') navigated.value = true
  if (!shows && e.key !== 'Enter') return
  e.preventDefault()
  e.stopPropagation()
  if (e.key === 'Enter') submit()
}
</script>

<template>
  <form role="search" @submit.prevent="submit" @keydown.capture="keydown">
    <label :for="id" class="block text-body font-semibold">{{ label }}</label>
    <ComboboxRoot
      v-model:open="open" class="relative mt-2" ignore-filter :model-value="null"
      :reset-search-term-on-blur="false" :reset-search-term-on-select="false" @update:model-value="choose"
    >
      <ComboboxAnchor class="flex rounded-panel border-2 border-ink bg-paper focus-within:outline-3 focus-within:outline-offset-2 focus-within:outline-petrol">
        <ComboboxInput
          :id="id" v-model="query" enterkeyhint="search" spellcheck="false"
          class="min-h-14 w-full min-w-0 rounded-panel bg-transparent px-4 text-lead outline-none sm:px-5"
        />
        <button type="submit" class="m-1.5 inline-flex min-w-11 shrink-0 items-center justify-center gap-2 rounded-control bg-petrol px-3 font-semibold text-paper transition-colors duration-150 hover:bg-petrol-deep sm:px-5">
          <IconSearch aria-hidden="true" /><span class="sr-only sm:not-sr-only">Buscar</span>
        </button>
      </ComboboxAnchor>
      <ComboboxContent class="absolute inset-x-0 top-full z-30 mt-2 max-h-96 overflow-y-auto rounded-panel border-2 border-ink bg-paper p-2" aria-label="Resultados">
        <ComboboxViewport>
          <p v-if="!count" class="px-3 py-3">
            <template v-if="loading">Buscando…</template>
            <template v-else-if="failed">No se ha podido buscar. Vuelve a intentarlo.</template>
            <template v-else>No hay nada con «{{ text }}». Prueba solo con un apellido o con menos palabras.</template>
          </p>
          <template v-for="g in groups" :key="g.title">
            <ComboboxGroup v-if="g.hits.length" class="not-first:mt-2">
              <ComboboxLabel class="px-3 pt-2 pb-1 text-note font-semibold text-ink-soft">{{ g.title }}</ComboboxLabel>
              <ComboboxItem
                v-for="h in g.hits" :key="h.id" :value="h" :text-value="h.text"
                class="min-h-11 cursor-pointer rounded-control px-3 py-2 hover:bg-petrol-wash" :class="navigated && 'data-highlighted:bg-petrol-wash'"
              >
                <span class="block font-semibold">{{ h.text }}</span>
                <span v-if="h.detail" class="block text-note text-ink-soft">{{ h.detail }}</span>
              </ComboboxItem>
            </ComboboxGroup>
          </template>
        </ComboboxViewport>
      </ComboboxContent>
    </ComboboxRoot>
    <p class="sr-only" role="status">{{ status }}</p>
  </form>
</template>
