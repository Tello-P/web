<script setup lang="ts">
import { ref } from 'vue'
import { searchProfessors } from '../../api/professors'
import type { ProfessorSearchResult } from '../../types/api'
import { useAuthStore } from '../../stores/auth'

const name = ref('')
const results = ref<ProfessorSearchResult[]>([])
const loading = ref(false)
const auth = useAuthStore()

async function search() {
  if (!name.value.trim()) {
    results.value = []
    return
  }
  loading.value = true
  try {
    const all = await searchProfessors(name.value.trim())
    results.value = all.filter(r => r.status === 'published')
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <div class="space-y-8">

    <div class="rounded-xl bg-purple-700 px-8 py-12 text-center text-white space-y-4">
      <h1 class="text-3xl font-bold">Descubre cómo son tus profes</h1>
      <p class="text-purple-200 text-base">Lee reseñas reales de otros estudiantes sobre profesores de tu universidad.</p>

      <div class="relative mx-auto max-w-md">
        <svg class="absolute left-3 top-1/2 -translate-y-1/2 h-5 w-5 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
          <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11A6 6 0 115 11a6 6 0 0112 0z" />
        </svg>
        <input
          v-model="name"
          type="search"
          placeholder="Nombre del profesor…"
          class="w-full rounded-lg border-0 pl-10 pr-4 py-3 text-gray-800 focus:outline-none focus:ring-2 focus:ring-purple-300 shadow-sm"
          @input="search"
        />
      </div>
    </div>

    <p v-if="loading" class="text-center text-sm text-gray-500">Buscando…</p>

    <div v-if="results.length > 0" class="space-y-3">
      <RouterLink
        v-for="r in results"
        :key="r.id"
        :to="{ name: 'professor-detail', params: { id: r.id } }"
        class="flex items-center justify-between rounded-xl border border-gray-200 bg-white shadow-sm p-5 hover:shadow-md hover:border-purple-300 transition"
      >
        <div class="min-w-0 space-y-0.5">
          <p class="font-semibold text-gray-800">{{ r.fullName }}</p>
          <p v-if="r.universityAcronyms.length" class="text-xs text-purple-700 font-medium">
            {{ r.universityAcronyms.join(' · ') }}
          </p>
          <p v-if="r.subjectNames.length" class="text-xs text-gray-500 truncate">
            {{ r.subjectNames.join(' · ') }}
          </p>
        </div>
        <svg class="h-5 w-5 text-gray-400 shrink-0 ml-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
          <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
        </svg>
      </RouterLink>
    </div>

    <div v-if="!loading && name && results.length === 0" class="rounded-xl border border-purple-100 bg-purple-50 p-6 text-center space-y-3">
      <p class="text-gray-600">No encontramos a <strong>{{ name }}</strong> en nuestra base de datos.</p>
      <p class="text-sm text-purple-700 font-medium">¿Lo conoces? ¡Añádelo tú!</p>
      <RouterLink
        v-if="auth.isAuthenticated"
        :to="{ name: 'contribute' }"
        class="inline-block rounded-lg bg-purple-700 px-5 py-2 text-sm text-white font-medium hover:bg-purple-800 transition"
      >
        Añadir profesor
      </RouterLink>
      <RouterLink
        v-else
        :to="{ name: 'login', query: { redirect: '/contribute' } }"
        class="inline-block rounded-lg bg-purple-700 px-5 py-2 text-sm text-white font-medium hover:bg-purple-800 transition"
      >
        Inicia sesión para añadirlo
      </RouterLink>
    </div>

    <div
      v-if="!auth.isAuthenticated && !name"
      class="rounded-xl border border-purple-100 bg-purple-50 p-6 text-center space-y-3"
    >
      <p class="text-purple-800 font-medium">¿Quieres dejar tu opinión sobre un profesor?</p>
      <p class="text-sm text-purple-600">Crea una cuenta gratis y empieza a valorar.</p>
      <RouterLink
        to="/register"
        class="inline-block rounded-lg bg-purple-700 px-5 py-2 text-sm text-white font-medium hover:bg-purple-800 transition"
      >
        Crear cuenta
      </RouterLink>
    </div>

  </div>
</template>
