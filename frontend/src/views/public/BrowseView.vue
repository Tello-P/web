<script setup lang="ts">
import { onMounted, ref, watch, useId } from 'vue'
import {
  listUniversities,
  listDegreesByUniversity,
  listSubjectsByDegree,
  listProfessorSubjectsBySubject,
  getProfessor,
} from '../../api/professors'
import type { Professor } from '../../types/api'
import { useLatest } from '../../composables/useLatest'
import { formatAverage, formatReviewCount } from '../../utils/format'
import { useAuthStore } from '../../stores/auth'
import { errorStatus } from '../../utils/errors'

const uid = useId()

const auth = useAuthStore()

const selectedUniversity = ref('')
const selectedDegree = ref('')
const selectedSubject = ref('')

const { items: universities, error: universitiesError, load: loadUniversities } = useLatest(
  listUniversities, 'No se pudieron cargar las universidades. Recarga la página.',
)
const { items: degrees, loading: loadingDegrees, error: degreesError, load: loadDegrees, clear: clearDegrees } = useLatest(
  listDegreesByUniversity, 'No se pudieron cargar los grados.',
)
const { items: subjects, loading: loadingSubjects, error: subjectsError, load: loadSubjects, clear: clearSubjects } = useLatest(
  listSubjectsByDegree, 'No se pudieron cargar las asignaturas.',
)
const { items: professors, loading: loadingProfessors, error: professorsError, load: loadProfessors, clear: clearProfessors } = useLatest(
  publishedProfessorsOf, 'No se pudieron cargar los profesores. Inténtalo de nuevo.',
)

// Para un anónimo la ficha de un profesor sin publicar es un 404: se omite,
// igual que se omiten las que llegan sin publicar a un usuario con sesión.
async function publishedProfessorsOf(subjectId: string): Promise<Professor[]> {
  const links = await listProfessorSubjectsBySubject(subjectId)
  const ids = [...new Set(links.map((l) => l.professor.split('/').pop()!))]
  const found = await Promise.all(ids.map((id) => getProfessor(id).catch((e: unknown) => {
    if (errorStatus(e) === 404) return null
    throw e
  })))
  return found.filter((p) => p?.status === 'published') as Professor[]
}

onMounted(() => loadUniversities(undefined))

watch(selectedUniversity, (id) => {
  selectedDegree.value = ''
  if (id) loadDegrees(id)
  else clearDegrees()
})

watch(selectedDegree, (id) => {
  selectedSubject.value = ''
  if (id) loadSubjects(id)
  else clearSubjects()
})

watch(selectedSubject, (id) => {
  if (id) loadProfessors(id)
  else clearProfessors()
})
</script>

<template>
  <div class="space-y-8">

    <div class="rounded-xl bg-purple-700 px-8 py-10 text-white space-y-2">
      <h1 class="text-3xl font-bold">Explorar por universidad</h1>
      <p class="text-purple-200">Navega por universidad, grado y asignatura para encontrar profesores.</p>
    </div>

    <div class="grid gap-4 sm:grid-cols-3">
      <!-- Universidad -->
      <div class="space-y-1">
        <label :for="`${uid}-selectedUniversity`" class="block text-sm font-medium text-gray-700">Universidad</label>
        <select :id="`${uid}-selectedUniversity`"
          v-model="selectedUniversity"
          class="w-full rounded-lg border border-gray-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-purple-500"
        >
          <option value="">Selecciona una universidad…</option>
          <option v-for="u in universities" :key="u.id" :value="u.id">
            {{ u.name }}
          </option>
        </select>
        <p v-if="universitiesError" role="alert" class="text-xs text-red-600">{{ universitiesError }}</p>
      </div>

      <!-- Grado -->
      <div class="space-y-1">
        <label :for="`${uid}-selectedDegree`" class="block text-sm font-medium text-gray-700">Grado</label>
        <select :id="`${uid}-selectedDegree`"
          v-model="selectedDegree"
          :disabled="!selectedUniversity || loadingDegrees"
          class="w-full rounded-lg border border-gray-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-purple-500 disabled:bg-gray-100 disabled:text-gray-400"
        >
          <option value="">
            {{ loadingDegrees ? 'Cargando…' : 'Selecciona un grado…' }}
          </option>
          <option v-for="d in degrees" :key="d.id" :value="d.id">
            {{ d.name }}
          </option>
        </select>
        <p v-if="degreesError" role="alert" class="text-xs text-red-600">{{ degreesError }}</p>
        <p v-else-if="selectedUniversity && !loadingDegrees && degrees.length === 0" class="text-xs text-gray-400">
          No hay grados registrados para esta universidad.
        </p>
      </div>

      <!-- Asignatura -->
      <div class="space-y-1">
        <label :for="`${uid}-selectedSubject`" class="block text-sm font-medium text-gray-700">Asignatura</label>
        <select :id="`${uid}-selectedSubject`"
          v-model="selectedSubject"
          :disabled="!selectedDegree || loadingSubjects"
          class="w-full rounded-lg border border-gray-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-purple-500 disabled:bg-gray-100 disabled:text-gray-400"
        >
          <option value="">
            {{ loadingSubjects ? 'Cargando…' : 'Selecciona una asignatura…' }}
          </option>
          <option v-for="s in subjects" :key="s.id" :value="s.id">
            {{ s.name }}{{ s.year ? ` (año ${s.year})` : '' }}
          </option>
        </select>
        <p v-if="subjectsError" role="alert" class="text-xs text-red-600">{{ subjectsError }}</p>
        <p v-else-if="selectedDegree && !loadingSubjects && subjects.length === 0" class="text-xs text-gray-400">
          No hay asignaturas registradas para este grado.
        </p>
      </div>
    </div>

    <!-- Resultados de profesores -->
    <div v-if="selectedSubject">
      <p v-if="loadingProfessors" class="text-center text-gray-500 py-8">Cargando profesores…</p>

      <p v-else-if="professorsError" role="alert" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-600">{{ professorsError }}</p>

      <div v-else-if="professors.length > 0" class="space-y-3">
        <h2 class="text-lg font-semibold text-gray-700">
          Profesores que imparten esta asignatura
        </h2>
        <RouterLink
          v-for="p in professors"
          :key="p.id"
          :to="{ name: 'professor-detail', params: { id: p.id } }"
          class="flex items-center justify-between rounded-xl border border-gray-200 bg-white shadow-sm p-5 hover:shadow-md hover:border-purple-300 transition"
        >
          <div class="space-y-1">
            <p class="font-semibold text-gray-800">{{ p.fullName }}</p>
            <p v-if="p.reviewCount === 0" class="text-sm text-gray-500">Aún sin valoraciones</p>
            <div v-else class="flex items-center gap-1 text-sm text-gray-500">
              <svg class="h-4 w-4 text-yellow-400" fill="currentColor" viewBox="0 0 20 20">
                <path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z" />
              </svg>
              <span>{{ formatAverage(p.globalRatingCache, p.reviewCount) }} / 10</span>
              <span class="text-gray-300">·</span>
              <span>{{ formatReviewCount(p.reviewCount) }}</span>
            </div>
          </div>
          <svg class="h-5 w-5 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
            <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
          </svg>
        </RouterLink>
      </div>

      <div
        v-else
        class="rounded-xl border border-gray-200 bg-white shadow-sm p-10 text-center text-gray-400"
      >
        No hay profesores registrados para esta asignatura aún.
      </div>
    </div>

    <!-- Prompt contribuir -->
    <div class="rounded-xl border border-purple-100 bg-purple-50 p-6 text-center space-y-3">
      <p class="text-gray-600">¿No encuentras tu grado, asignatura o profesor?</p>
      <p class="text-sm text-purple-700 font-medium">¡Añádelo y ayuda a otros estudiantes!</p>
      <RouterLink
        v-if="auth.isAuthenticated"
        :to="{ name: 'contribute' }"
        class="inline-block rounded-lg bg-purple-700 px-5 py-2 text-sm text-white font-medium hover:bg-purple-800 transition"
      >
        Añadir grado / asignatura / profesor
      </RouterLink>
      <RouterLink
        v-else
        :to="{ name: 'login', query: { redirect: '/contribute' } }"
        class="inline-block rounded-lg bg-purple-700 px-5 py-2 text-sm text-white font-medium hover:bg-purple-800 transition"
      >
        Inicia sesión para añadirlo
      </RouterLink>
    </div>

  </div>
</template>
