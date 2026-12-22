<script setup lang="ts">
import { computed, useId, watch } from 'vue'
import { useProfessorSearch } from '../../composables/useProfessorSearch'

const uid = useId()

/** Id del profesor elegido, o cadena vacía. */
const model = defineModel<string>({ required: true })
const { query, results, searching, error } = useProfessorSearch()
watch(query, () => { model.value = '' })

const empty = computed(() => query.value.trim() !== '' && !searching.value && !error.value && results.value.length === 0)
</script>

<template>
  <div class="grid gap-2 sm:grid-cols-2">
    <div class="space-y-1">
      <label :for="`${uid}-name`" class="block text-xs font-medium text-gray-700">Buscar la ficha del profesor</label>
      <input
        :id="`${uid}-name`"
        v-model="query"
        type="search"
        placeholder="Nombre del profesor"
        class="w-full rounded-lg border border-gray-300 px-3 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-purple-500"
      />
    </div>
    <div class="space-y-1">
      <label :for="`${uid}-choice`" class="block text-xs font-medium text-gray-700">Ficha afectada</label>
      <select
        :id="`${uid}-choice`"
        v-model="model"
        :disabled="results.length === 0"
        class="w-full rounded-lg border border-gray-300 px-3 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-purple-500 disabled:bg-gray-100 disabled:text-gray-400"
      >
        <option value="">{{ searching ? 'Buscando…' : 'Selecciona…' }}</option>
        <option v-for="p in results" :key="p.id" :value="p.id">
          {{ [p.fullName, ...p.universityAcronyms, ...p.subjectNames].join(' · ') }}
        </option>
      </select>
    </div>
    <p v-if="error" role="alert" class="text-xs text-red-600">{{ error }}</p>
    <p v-if="empty" class="text-xs text-gray-500">No hay ninguna ficha con ese nombre.</p>
  </div>
</template>
