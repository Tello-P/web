<script setup lang="ts">
import { computed, useId, watch } from 'vue'
import { useProfessorSearch } from '../../composables/useProfessorSearch'
import type { ProfessorSearchResult } from '../../types/api'
import { statusLabel } from '../../utils/admin'
import { formatList } from '../../utils/ratings'
import FieldError from '../ui/FieldError.vue'
import TextField from '../ui/TextField.vue'

const { label = 'Buscar la ficha del docente' } = defineProps<{ label?: string }>()
/** Id del docente elegido, o cadena vacía. */
const model = defineModel<string>({ required: true })
const { query, results, searching, error } = useProfessorSearch()
const id = useId()
// Cambiar la búsqueda anula la elección: equivocarse de ficha no tiene vuelta atrás.
watch(query, () => { model.value = '' })

const empty = computed(() => query.value.trim() !== '' && !searching.value && !error.value && results.value.length === 0)
const where = (p: ProfessorSearchResult) =>
  p.subjectNames.length ? `${formatList(p.subjectNames)} (${formatList(p.universityAcronyms)})` : 'Sin asignaturas'
</script>

<template>
  <div class="max-w-reading">
    <TextField v-model="query" type="search" :label="label" autocomplete="off" />
    <p v-if="searching" role="status" class="mt-2 text-note text-ink-soft">Buscando…</p>
    <div v-if="error" role="alert"><FieldError :text="error" /></div>
    <p v-if="empty" role="status" class="mt-2 text-note text-ink-soft">No hay ninguna ficha con ese nombre.</p>
    <fieldset v-if="results.length" class="mt-2">
      <legend class="sr-only">Elige la ficha</legend>
      <label v-for="p in results" :key="p.id" class="flex min-h-11 cursor-pointer items-start gap-3 rounded-control px-2 py-2 hover:bg-petrol-wash">
        <input v-model="model" type="radio" :name="id" :value="p.id" class="mt-1 size-4 shrink-0 accent-petrol">
        <span class="min-w-0 break-words">
          <strong class="font-semibold">{{ p.fullName }}</strong><span v-if="p.status !== 'published'" class="text-note text-ink-soft">, {{ statusLabel(p.status).toLowerCase() }}</span>
          <span class="block text-note text-ink-soft">{{ where(p) }}</span>
        </span>
      </label>
    </fieldset>
  </div>
</template>
