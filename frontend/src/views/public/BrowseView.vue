<script setup lang="ts">
import { computed, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import {
  getProfessor, listDegreesByUniversity, listProfessorsByUniversity, listProfessorSubjectsBySubject, listSubjectsByDegree, listUniversities,
} from '../../api/professors'
import ProfessorRow from '../../components/professor/ProfessorRow.vue'
import LoadError from '../../components/ui/LoadError.vue'
import LoadingNote from '../../components/ui/LoadingNote.vue'
import SelectField from '../../components/ui/SelectField.vue'
import { useLatest } from '../../composables/useLatest'
import { setPageTitle } from '../../composables/usePage'
import type { Professor } from '../../types/api'
import { errorStatus } from '../../utils/errors'

// Los filtros viven en la dirección: se comparten, y «atrás» los recupera.
const route = useRoute()
const router = useRouter()
const param = (name: string) => computed(() => (typeof route.query[name] === 'string' ? route.query[name] : ''))
const university = param('universidad')
const degree = param('grado')
const subject = param('asignatura')
const go = (query: Record<string, string>) => router.push({ name: 'browse', query: Object.fromEntries(Object.entries(query).filter(([, v]) => v)) })

const universities = useLatest(listUniversities, 'No se han podido cargar las universidades.')
const degrees = useLatest(listDegreesByUniversity, 'No se han podido cargar los grados.')
const subjects = useLatest(listSubjectsByDegree, 'No se han podido cargar las asignaturas.')
const professors = useLatest(findProfessors, 'No se han podido cargar los docentes.')

// La API no da los docentes de una asignatura de una vez: se piden uno a uno.
// Una ficha que no es pública responde 404 y se omite.
async function findProfessors(by: { subject?: string; university?: string }): Promise<Professor[]> {
  if (!by.subject) return (await listProfessorsByUniversity(by.university!)).filter((p) => p.status === 'published')
  const links = await listProfessorSubjectsBySubject(by.subject)
  const ids = [...new Set(links.map((l) => l.professor.split('/').pop()!))]
  const found = await Promise.all(ids.map((id) => getProfessor(id).catch((e: unknown) => {
    if (errorStatus(e) === 404) return null
    throw e
  })))
  return found.filter((p): p is Professor => p?.status === 'published').sort((a, b) => a.fullName.localeCompare(b.fullName, 'es'))
}

const loadProfessors = () => professors.load(subject.value ? { subject: subject.value } : { university: university.value })
universities.load(undefined)
watch(university, (id) => { if (id) degrees.load(id); else degrees.clear() }, { immediate: true })
watch(degree, (id) => { if (id) subjects.load(id); else subjects.clear() }, { immediate: true })
watch([university, degree, subject], () => {
  // Con grado y sin asignatura se eligen asignaturas, no docentes.
  if (subject.value || (university.value && !degree.value)) loadProfessors()
  else professors.clear()
}, { immediate: true })

const name = (list: { id: string; name: string }[], id: string) => list.find((x) => x.id === id)?.name
const heading = computed(() =>
  name(subjects.items.value, subject.value) ?? name(degrees.items.value, degree.value) ?? name(universities.items.value, university.value) ?? 'Explorar')
watch(heading, (text) => setPageTitle(text), { immediate: true })
const YEARS = ['Primer', 'Segundo', 'Tercer', 'Cuarto', 'Quinto', 'Sexto']
const byYear = computed(() => {
  const years = [...new Set(subjects.items.value.map((s) => s.year))].sort((a, b) => a - b)
  return years.map((y) => ({ title: YEARS[y - 1] ? `${YEARS[y - 1]} curso` : `Curso ${y}`, list: subjects.items.value.filter((s) => s.year === y) }))
})
const options = (list: { id: string; name: string }[], none: string) => [{ value: '', text: none }, ...list.map((x) => ({ value: x.id, text: x.name }))]
</script>

<template>
  <div class="page pt-8 pb-24 sm:pt-12">
    <h1 class="text-name font-extrabold tracking-[-0.025em] break-words">{{ heading }}</h1>
    <div class="mt-7 grid gap-4 md:grid-cols-3">
      <SelectField label="Universidad" :model-value="university" :options="options(universities.items.value, 'Elige una')" @update:model-value="go({ universidad: $event })" />
      <SelectField label="Grado" :model-value="degree" :disabled="!university" :options="options(degrees.items.value, 'Todos')" @update:model-value="go({ universidad: university, grado: $event })" />
      <SelectField label="Asignatura" :model-value="subject" :disabled="!degree" :options="options(subjects.items.value, 'Todas')" @update:model-value="go({ universidad: university, grado: degree, asignatura: $event })" />
    </div>

    <div class="mt-12">
      <LoadError v-if="universities.error.value" :text="universities.error.value" @retry="universities.load(undefined)" />
      <LoadError v-else-if="degrees.error.value" :text="degrees.error.value" @retry="degrees.load(university)" />
      <LoadError v-else-if="subjects.error.value" :text="subjects.error.value" @retry="subjects.load(degree)" />

      <template v-else-if="!university">
        <LoadingNote v-if="universities.loading.value" />
        <ul class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
          <li v-for="u in universities.items.value" :key="u.id">
            <RouterLink :to="{ name: 'browse', query: { universidad: u.id } }" class="flex h-full items-baseline justify-between gap-4 rounded-panel bg-petrol-wash px-5 py-4 transition-colors duration-150 hover:bg-petrol-tint">
              <span class="font-bold">{{ u.name }}</span><span class="text-note text-ink-soft">{{ u.acronym }}</span>
            </RouterLink>
          </li>
        </ul>
      </template>

      <template v-else-if="degree && !subject">
        <LoadingNote v-if="subjects.loading.value" />
        <p v-else-if="!subjects.items.value.length" class="text-lead font-bold">Este grado aún no tiene asignaturas.</p>
        <section v-for="y in byYear" :key="y.title" class="mt-10 first:mt-0">
          <h2 class="text-heading font-bold">{{ y.title }}</h2>
          <ul class="mt-2 gap-x-10 sm:columns-2 lg:columns-3">
            <li v-for="s in y.list" :key="s.id"><RouterLink class="link inline-flex min-h-11 items-center" :to="{ name: 'browse', query: { universidad: university, grado: degree, asignatura: s.id } }">{{ s.name }}</RouterLink></li>
          </ul>
        </section>
      </template>

      <div v-else class="max-w-3xl">
        <h2 class="text-heading font-bold">{{ subject ? 'Quién la imparte' : 'Docentes' }}</h2>
        <LoadingNote v-if="professors.loading.value" class="mt-4" />
        <LoadError v-else-if="professors.error.value" class="mt-4" :text="professors.error.value" @retry="loadProfessors" />
        <p v-else-if="!professors.items.value.length" class="mt-3 font-reading text-reading">Aún no hay ninguno. Si has cursado algo aquí, puedes proponerlo.</p>
        <ul v-else class="mt-4 space-y-2"><ProfessorRow v-for="p in professors.items.value" :key="p.id" :professor="p" /></ul>
      </div>
    </div>

    <p class="mt-16 max-w-reading font-reading text-reading">¿No está tu grado, tu asignatura o tu docente? <RouterLink class="link" to="/contribute">Propón que lo añadamos</RouterLink>.</p>
  </div>
</template>
