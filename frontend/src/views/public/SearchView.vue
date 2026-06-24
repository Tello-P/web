<script setup lang="ts">
import { ref } from 'vue'
import { searchProfessors } from '../../api/professors'
import type { ProfessorSearchResult } from '../../types/api'

const name = ref('')
const results = ref<ProfessorSearchResult[]>([])
const loading = ref(false)

async function search() {
  if (!name.value.trim()) {
    results.value = []
    return
  }
  loading.value = true
  try {
    results.value = await searchProfessors(name.value.trim())
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <div class="space-y-4">
    <h1 class="text-xl font-semibold">Buscar profesor</h1>
    <input
      v-model="name"
      type="search"
      placeholder="Nombre del profesor"
      class="w-full rounded border px-3 py-2"
      @input="search"
    />
    <p v-if="loading" class="text-sm text-gray-500">Buscando…</p>
    <ul class="divide-y rounded border">
      <li v-for="r in results" :key="r.id" class="p-3">
        <RouterLink
          v-if="r.status === 'published'"
          :to="{ name: 'professor-detail', params: { id: r.id } }"
          class="text-purple-700 hover:underline"
        >
          {{ r.fullName }}
        </RouterLink>
        <span v-else class="text-gray-400">{{ r.fullName }} (pendiente de aprobación)</span>
      </li>
      <li v-if="!loading && name && results.length === 0" class="p-3 text-gray-500">
        Sin resultados.
      </li>
    </ul>
  </div>
</template>
