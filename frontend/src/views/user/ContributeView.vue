<script setup lang="ts">
import { ref, watch, computed, onMounted, useId } from 'vue'
import {
  listUniversities,
  listDegreesByUniversity,
  listSubjectsByDegree,
  createDegree,
  createSubject,
  createProfessor,
  createProfessorSubject,
} from '../../api/professors'
import { useProfessorSearch } from '../../composables/useProfessorSearch'
import type { University, Degree, Subject, Professor, ProfessorSearchResult } from '../../types/api'

const uid = useId()

type Tab = 'degree' | 'subject' | 'professor' | 'link'
const tab = ref<Tab>('professor')

const universities = ref<University[]>([])
onMounted(async () => { universities.value = await listUniversities() })

// ── Grado ─────────────────────────────────────────────────────────────────────
const degUniId = ref('')
const degForm = ref({ name: '' })
const degError = ref('')
const degSuccess = ref('')
const degSaving = ref(false)

async function submitDegree() {
  degError.value = ''
  degSuccess.value = ''
  degSaving.value = true
  try {
    const uni = universities.value.find((u) => u.id === degUniId.value)
    if (!uni) { degError.value = 'Selecciona una universidad.'; return }
    const created = await createDegree({ name: degForm.value.name, university: uni['@id'] })
    degSuccess.value = `Grado "${created.name}" añadido correctamente.`
    degForm.value.name = ''
    degUniId.value = ''
  } catch (e: unknown) {
    degError.value = apiError(e) || 'No se pudo crear el grado.'
  } finally {
    degSaving.value = false
  }
}

// ── Asignatura ────────────────────────────────────────────────────────────────
const subjUniId = ref('')
const subjDegrees = ref<Degree[]>([])
const subjForm = ref({ degreeId: '', name: '', year: 1 })
const subjError = ref('')
const subjSuccess = ref('')
const subjSaving = ref(false)

watch(subjUniId, async (id) => {
  subjDegrees.value = id ? await listDegreesByUniversity(id) : []
  subjForm.value.degreeId = ''
})

async function submitSubject() {
  subjError.value = ''
  subjSuccess.value = ''
  subjSaving.value = true
  try {
    const deg = subjDegrees.value.find((d) => d.id === subjForm.value.degreeId)
    if (!deg) { subjError.value = 'Selecciona un grado.'; return }
    const created = await createSubject({ name: subjForm.value.name, year: subjForm.value.year, degree: deg['@id'] })
    subjSuccess.value = `Asignatura "${created.name}" añadida correctamente.`
    subjForm.value.name = ''
    subjForm.value.year = 1
  } catch (e: unknown) {
    subjError.value = apiError(e) || 'No se pudo crear la asignatura.'
  } finally {
    subjSaving.value = false
  }
}

// ── Alta de profesor en dos pasos ─────────────────────────────────────────────
// Crear la ficha y vincularla son dos peticiones. Si falla la segunda, la ficha
// ya existe: se guarda para que reintentar no cree otra de la misma persona.
const unlinked = new Map<string, Professor>()

async function createAndLink(name: string, subjectIri: string): Promise<Professor> {
  const prof = unlinked.get(name) ?? await createProfessor({ fullName: name })
  unlinked.set(name, prof)
  await createProfessorSubject({ professor: prof['@id'], subject: subjectIri })
  unlinked.delete(name)
  return prof
}

function linkFailure(choice: ProfessorSearchResult | 'new' | null, name: string, reason: string): string {
  return choice === 'new' && unlinked.has(name.trim())
    ? `La ficha está creada, pero falta añadirle la asignatura. Vuelve a intentarlo. ${reason}`
    : reason
}

// ── Profesor ──────────────────────────────────────────────────────────────────
const profUniId = ref('')
const profDegrees = ref<Degree[]>([])
const profSubjects = ref<Subject[]>([])
const profForm = ref({ degreeId: '', subjectId: '', fullName: '' })
const profError = ref('')
const profSuccess = ref('')
const profSaving = ref(false)

const { query: profNameQuery, results: profSearchResults, searching: profSearching, error: profSearchError } = useProfessorSearch()
// null = sin selección, objeto = profesor existente elegido, 'new' = crear nuevo
const profChoice = ref<ProfessorSearchResult | 'new' | null>(null)
watch(profNameQuery, () => { profChoice.value = null })

watch(profUniId, async (id) => {
  profDegrees.value = id ? await listDegreesByUniversity(id) : []
  profForm.value.degreeId = ''
  profForm.value.subjectId = ''
  profSubjects.value = []
})

watch(() => profForm.value.degreeId, async (id) => {
  profSubjects.value = id ? await listSubjectsByDegree(id) : []
  profForm.value.subjectId = ''
})

const selectedSubject = computed(() =>
  profSubjects.value.find((s) => s.id === profForm.value.subjectId),
)

async function submitProfessor() {
  profError.value = ''
  profSuccess.value = ''
  profSaving.value = true
  try {
    if (!selectedSubject.value) { profError.value = 'Selecciona una asignatura.'; profSaving.value = false; return }
    if (!profChoice.value) { profError.value = 'Selecciona un profesor o elige crear uno nuevo.'; profSaving.value = false; return }

    if (profChoice.value === 'new') {
      const name = profNameQuery.value.trim()
      if (!name) { profError.value = 'Escribe el nombre del profesor.'; profSaving.value = false; return }
      const prof = await createAndLink(name, selectedSubject.value['@id'])
      profSuccess.value = `Profesor "${prof.fullName}" creado y añadido a "${selectedSubject.value.name}". Será revisado por un moderador.`
    } else {
      await createProfessorSubject({ professor: `/api/professors/${profChoice.value.id}`, subject: selectedSubject.value['@id'] })
      profSuccess.value = `"${profChoice.value.fullName}" añadido a "${selectedSubject.value.name}".`
    }
    profNameQuery.value = ''
    profChoice.value = null
    profForm.value.subjectId = ''
  } catch (e: unknown) {
    profError.value = linkFailure(profChoice.value, profNameQuery.value, apiError(e) || 'No se pudo completar la operación.')
  } finally {
    profSaving.value = false
  }
}

// ── Vincular asignatura → profesor (flujo inverso) ───────────────────────────
const linkUniId = ref('')
const linkDegrees = ref<Degree[]>([])
const linkSubjects = ref<Subject[]>([])
const linkSubjectId = ref('')
const { query: linkNameQuery, results: linkSearchResults, searching: linkSearching, error: linkSearchError } = useProfessorSearch()
const linkChoice = ref<ProfessorSearchResult | 'new' | null>(null)
const linkSaving = ref(false)
const linkError = ref('')
const linkSuccess = ref('')

watch(linkUniId, async (id) => {
  linkDegrees.value = id ? await listDegreesByUniversity(id) : []
  linkSubjectId.value = ''
  linkSubjects.value = []
})

watch(linkSubjectId, () => {
  linkChoice.value = null
})

watch(linkNameQuery, () => { linkChoice.value = null })

async function onLinkDegree(id: string) {
  linkSubjects.value = id ? await listSubjectsByDegree(id) : []
  linkSubjectId.value = ''
}

async function submitLink() {
  linkError.value = ''
  linkSuccess.value = ''
  if (!linkSubjectId.value || !linkChoice.value) return
  const subject = linkSubjects.value.find(s => s.id === linkSubjectId.value)
  if (!subject) return
  linkSaving.value = true
  try {
    if (linkChoice.value === 'new') {
      const name = linkNameQuery.value.trim()
      if (!name) { linkError.value = 'Escribe el nombre del profesor.'; linkSaving.value = false; return }
      const prof = await createAndLink(name, subject['@id'])
      linkSuccess.value = `Profesor "${prof.fullName}" creado y vinculado a "${subject.name}".`
    } else {
      await createProfessorSubject({ professor: `/api/professors/${linkChoice.value.id}`, subject: subject['@id'] })
      linkSuccess.value = `"${linkChoice.value.fullName}" vinculado a "${subject.name}".`
    }
    linkNameQuery.value = ''
    linkChoice.value = null
    linkSubjectId.value = ''
  } catch {
    linkError.value = linkFailure(linkChoice.value, linkNameQuery.value, 'No se pudo vincular. Puede que ya exista esa combinación.')
  } finally {
    linkSaving.value = false
  }
}

// ── Utilidad ──────────────────────────────────────────────────────────────────
function apiError(e: unknown): string {
  const data = (e as { response?: { data?: { detail?: string; violations?: { message: string }[] } } })?.response?.data
  if (data?.violations?.length) return data.violations.map((v) => v.message).join(' ')
  return data?.detail ?? ''
}
</script>

<template>
  <div class="space-y-6">
    <div>
      <h1 class="text-2xl font-bold text-gray-800">Contribuir</h1>
      <p class="mt-1 text-sm text-gray-500">Añade información que falte: profesores, asignaturas o grados.</p>
    </div>

    <!-- Tabs -->
    <div class="flex gap-1 rounded-xl bg-gray-100 p-1 flex-wrap">
      <button
        v-for="(label, key) in { professor: 'Crear profesor', link: 'Asignatura → Profesor', subject: 'Nueva asignatura', degree: 'Nuevo grado' }"
        :key="key"
        :class="['flex-1 min-w-fit rounded-lg py-2 px-3 text-sm font-medium transition',
          tab === key ? 'bg-white shadow text-purple-700' : 'text-gray-600 hover:text-gray-800']"
        @click="tab = key as Tab"
      >{{ label }}</button>
    </div>

    <!-- ── Profesor ─────────────────────────────────────────────────────────── -->
    <div v-if="tab === 'professor'" class="rounded-xl border border-gray-200 bg-white shadow-sm p-6 space-y-5">
      <div>
        <h2 class="text-base font-semibold text-gray-700">Añadir un profesor a una asignatura</h2>
        <p class="text-sm text-gray-500 mt-0.5">Busca primero si ya está registrado para evitar duplicados.</p>
      </div>

      <form class="space-y-5" @submit.prevent="submitProfessor">

        <!-- 1. Buscar profesor por nombre -->
        <div class="space-y-2">
          <label :for="`${uid}-profNameQuery`" class="block text-sm font-medium text-gray-700">Nombre del profesor</label>
          <div class="relative max-w-sm">
            <svg class="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
              <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11A6 6 0 115 11a6 6 0 0112 0z" />
            </svg>
            <input :id="`${uid}-profNameQuery`"
              v-model="profNameQuery"
              type="text"
              placeholder="Escribe para buscar…"
              class="w-full rounded-lg border border-gray-300 pl-9 pr-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-purple-500"
            />
          </div>
          <p v-if="profSearching" class="text-xs text-gray-400">Buscando…</p>

          <!-- Resultados de búsqueda -->
          <p v-if="profSearchError" role="alert" class="text-xs text-red-600">{{ profSearchError }}</p>
          <div v-if="profNameQuery.trim() && !profSearching && !profSearchError" class="space-y-2 max-w-lg">
            <!-- Publicados: seleccionables -->
            <template v-if="profSearchResults.filter(r => r.status === 'published').length">
              <p class="text-xs text-gray-500 font-medium">Profesores encontrados — selecciona si es el mismo:</p>
              <button
                v-for="r in profSearchResults.filter(r => r.status === 'published')"
                :key="r.id"
                type="button"
                :class="['w-full text-left rounded-lg border px-4 py-3 transition space-y-0.5',
                  profChoice === r
                    ? 'border-purple-500 bg-purple-50 ring-1 ring-purple-500'
                    : 'border-gray-200 bg-white hover:border-purple-300']"
                @click="profChoice = profChoice === r ? null : r"
              >
                <p class="text-sm font-semibold text-gray-800">{{ r.fullName }}</p>
                <p v-if="r.universityAcronyms.length" class="text-xs text-purple-700 font-medium">{{ r.universityAcronyms.join(' · ') }}</p>
                <p v-if="r.subjectNames.length" class="text-xs text-gray-500">Da: {{ r.subjectNames.join(', ') }}</p>
                <p v-else class="text-xs text-gray-400">Sin asignaturas registradas</p>
              </button>
              <p class="text-xs text-gray-400">¿No está en la lista?</p>
            </template>
            <p v-else-if="!profSearchResults.filter(r => r.status === 'pending').length" class="text-xs text-gray-400">No encontramos a nadie con ese nombre.</p>

            <!-- Pendientes: solo aviso, no seleccionables -->
            <div
              v-for="r in profSearchResults.filter(r => r.status === 'pending')"
              :key="r.id"
              class="w-full rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 space-y-0.5"
            >
              <div class="flex items-center gap-2">
                <p class="text-sm font-semibold text-gray-700">{{ r.fullName }}</p>
                <span class="rounded-full bg-amber-200 px-2 py-0.5 text-xs text-amber-800">Pendiente de revisión</span>
              </div>
              <p v-if="r.universityAcronyms.length" class="text-xs text-gray-500">{{ r.universityAcronyms.join(' · ') }}</p>
              <p class="text-xs text-amber-700">Este profesor ya ha sido enviado y está esperando aprobación.</p>
            </div>

            <!-- Opción de crear nuevo (solo si no hay pendiente con el mismo nombre exacto) -->
            <button
              v-if="unlinked.has(profNameQuery.trim()) || !profSearchResults.some(r => r.status === 'pending' && r.fullName.toLowerCase() === profNameQuery.trim().toLowerCase())"
              type="button"
              :class="['w-full text-left rounded-lg border px-4 py-3 transition',
                profChoice === 'new'
                  ? 'border-purple-500 bg-purple-50 ring-1 ring-purple-500'
                  : 'border-dashed border-gray-300 hover:border-purple-400']"
              @click="profChoice = profChoice === 'new' ? null : 'new'"
            >
              <p class="text-sm font-medium text-purple-700">+ Crear "{{ profNameQuery }}" como nuevo profesor</p>
              <p class="text-xs text-gray-500 mt-0.5">Solo si no aparece en la lista de arriba.</p>
            </button>
          </div>
        </div>

        <!-- 2. Asignatura (visible cuando hay nombre y elección) -->
        <template v-if="profChoice">
          <div class="border-t border-gray-100 pt-4 grid gap-4 sm:grid-cols-3">
            <div class="space-y-1">
              <label :for="`${uid}-profUniId`" class="block text-sm font-medium text-gray-700">Universidad</label>
              <select :id="`${uid}-profUniId`" v-model="profUniId"
                class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-purple-500">
                <option value="">Selecciona…</option>
                <option v-for="u in universities" :key="u.id" :value="u.id">{{ u.acronym }} — {{ u.name }}</option>
              </select>
            </div>
            <div class="space-y-1">
              <label :for="`${uid}-profForm-degreeId`" class="block text-sm font-medium text-gray-700">Grado</label>
              <select :id="`${uid}-profForm-degreeId`" v-model="profForm.degreeId" :disabled="!profUniId"
                class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-purple-500 disabled:bg-gray-100 disabled:text-gray-400">
                <option value="">Selecciona…</option>
                <option v-for="d in profDegrees" :key="d.id" :value="d.id">{{ d.name }}</option>
              </select>
            </div>
            <div class="space-y-1">
              <label :for="`${uid}-profForm-subjectId`" class="block text-sm font-medium text-gray-700">Asignatura</label>
              <select :id="`${uid}-profForm-subjectId`" v-model="profForm.subjectId" :disabled="!profForm.degreeId"
                class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-purple-500 disabled:bg-gray-100 disabled:text-gray-400">
                <option value="">Selecciona…</option>
                <option v-for="s in profSubjects" :key="s.id" :value="s.id">{{ s.name }}</option>
              </select>
            </div>
          </div>
        </template>

        <p v-if="profError" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-600">{{ profError }}</p>
        <p v-if="profSuccess" class="rounded-lg bg-green-50 px-3 py-2 text-sm text-green-700">{{ profSuccess }}</p>

        <button
          v-if="profChoice"
          type="submit"
          :disabled="profSaving || !profForm.subjectId"
          class="rounded-lg bg-purple-700 px-5 py-2 text-sm text-white font-medium hover:bg-purple-800 transition disabled:opacity-50"
        >
          {{ profSaving ? 'Guardando…' : profChoice === 'new' ? 'Crear y añadir a asignatura' : 'Añadir a asignatura' }}
        </button>
      </form>
    </div>

    <!-- ── Vincular asignatura → profesor ───────────────────────────────────── -->
    <div v-if="tab === 'link'" class="rounded-xl border border-gray-200 bg-white shadow-sm p-6 space-y-5">
      <div>
        <h2 class="text-base font-semibold text-gray-700">Vincular una asignatura con un profesor</h2>
        <p class="text-sm text-gray-500 mt-0.5">Elige la asignatura primero y luego busca al profesor.</p>
      </div>

      <form class="space-y-5" @submit.prevent="submitLink">

        <!-- 1. Seleccionar asignatura -->
        <div class="grid gap-4 sm:grid-cols-3">
          <div class="space-y-1">
            <label :for="`${uid}-linkUniId`" class="block text-sm font-medium text-gray-700">Universidad</label>
            <select :id="`${uid}-linkUniId`" v-model="linkUniId"
              class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-purple-500">
              <option value="">Selecciona…</option>
              <option v-for="u in universities" :key="u.id" :value="u.id">{{ u.acronym }} — {{ u.name }}</option>
            </select>
          </div>
          <div class="space-y-1">
            <label :for="`${uid}-linkDegreeId`" class="block text-sm font-medium text-gray-700">Grado</label>
            <select :id="`${uid}-linkDegreeId`" :disabled="!linkUniId"
              class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-purple-500 disabled:bg-gray-100 disabled:text-gray-400"
              @change="onLinkDegree(($event.target as HTMLSelectElement).value)">
              <option value="">Selecciona…</option>
              <option v-for="d in linkDegrees" :key="d.id" :value="d.id">{{ d.name }}</option>
            </select>
          </div>
          <div class="space-y-1">
            <label :for="`${uid}-linkSubjectId`" class="block text-sm font-medium text-gray-700">Asignatura</label>
            <select :id="`${uid}-linkSubjectId`" v-model="linkSubjectId" :disabled="!linkSubjects.length"
              class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-purple-500 disabled:bg-gray-100 disabled:text-gray-400">
              <option value="">Selecciona…</option>
              <option v-for="s in linkSubjects" :key="s.id" :value="s.id">{{ s.name }}</option>
            </select>
          </div>
        </div>

        <!-- 2. Buscar profesor (solo cuando hay asignatura seleccionada) -->
        <template v-if="linkSubjectId">
          <div class="border-t border-gray-100 pt-4 space-y-2">
            <label :for="`${uid}-linkNameQuery`" class="block text-sm font-medium text-gray-700">Profesor a vincular</label>
            <div class="relative max-w-sm">
              <svg class="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11A6 6 0 115 11a6 6 0 0112 0z" />
              </svg>
              <input :id="`${uid}-linkNameQuery`"
                v-model="linkNameQuery"
                type="text"
                placeholder="Busca al profesor por nombre…"
                class="w-full rounded-lg border border-gray-300 pl-9 pr-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-purple-500"
              />
            </div>
            <p v-if="linkSearching" class="text-xs text-gray-400">Buscando…</p>

            <p v-if="linkSearchError" role="alert" class="text-xs text-red-600">{{ linkSearchError }}</p>
            <div v-if="linkNameQuery.trim() && !linkSearching && !linkSearchError" class="space-y-2 max-w-lg">
              <!-- Publicados: seleccionables -->
              <template v-if="linkSearchResults.filter(r => r.status === 'published').length">
                <p class="text-xs text-gray-500 font-medium">Coincidencias — selecciona si es el mismo:</p>
                <button
                  v-for="r in linkSearchResults.filter(r => r.status === 'published')"
                  :key="r.id"
                  type="button"
                  :class="['w-full text-left rounded-lg border px-4 py-3 transition space-y-0.5',
                    linkChoice === r
                      ? 'border-purple-500 bg-purple-50 ring-1 ring-purple-500'
                      : 'border-gray-200 bg-white hover:border-purple-300']"
                  @click="linkChoice = linkChoice === r ? null : r"
                >
                  <p class="text-sm font-semibold text-gray-800">{{ r.fullName }}</p>
                  <p v-if="r.universityAcronyms.length" class="text-xs text-purple-700 font-medium">{{ r.universityAcronyms.join(' · ') }}</p>
                  <p v-if="r.subjectNames.length" class="text-xs text-gray-500">Da: {{ r.subjectNames.join(', ') }}</p>
                  <p v-else class="text-xs text-gray-400">Sin asignaturas registradas</p>
                </button>
                <p class="text-xs text-gray-400">¿No aparece?</p>
              </template>
              <p v-else-if="!linkSearchResults.filter(r => r.status === 'pending').length" class="text-xs text-gray-400">No encontramos a nadie con ese nombre.</p>

              <!-- Pendientes: solo aviso -->
              <div
                v-for="r in linkSearchResults.filter(r => r.status === 'pending')"
                :key="r.id"
                class="w-full rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 space-y-0.5"
              >
                <div class="flex items-center gap-2">
                  <p class="text-sm font-semibold text-gray-700">{{ r.fullName }}</p>
                  <span class="rounded-full bg-amber-200 px-2 py-0.5 text-xs text-amber-800">Pendiente de revisión</span>
                </div>
                <p v-if="r.universityAcronyms.length" class="text-xs text-gray-500">{{ r.universityAcronyms.join(' · ') }}</p>
                <p class="text-xs text-amber-700">Este profesor ya ha sido enviado y está esperando aprobación.</p>
              </div>

              <button
                v-if="unlinked.has(linkNameQuery.trim()) || !linkSearchResults.some(r => r.status === 'pending' && r.fullName.toLowerCase() === linkNameQuery.trim().toLowerCase())"
                type="button"
                :class="['w-full text-left rounded-lg border px-4 py-3 transition',
                  linkChoice === 'new'
                    ? 'border-purple-500 bg-purple-50 ring-1 ring-purple-500'
                    : 'border-dashed border-gray-300 hover:border-purple-400']"
                @click="linkChoice = linkChoice === 'new' ? null : 'new'"
              >
                <p class="text-sm font-medium text-purple-700">+ Crear "{{ linkNameQuery }}" como nuevo profesor</p>
                <p class="text-xs text-gray-500 mt-0.5">Solo si no aparece en la lista de arriba.</p>
              </button>
            </div>
          </div>
        </template>

        <p v-if="linkError" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-600">{{ linkError }}</p>
        <p v-if="linkSuccess" class="rounded-lg bg-green-50 px-3 py-2 text-sm text-green-700">{{ linkSuccess }}</p>

        <button
          v-if="linkChoice"
          type="submit"
          :disabled="linkSaving"
          class="rounded-lg bg-purple-700 px-5 py-2 text-sm text-white font-medium hover:bg-purple-800 transition disabled:opacity-50"
        >
          {{ linkSaving ? 'Guardando…' : linkChoice === 'new' ? 'Crear y vincular' : 'Vincular' }}
        </button>
      </form>
    </div>

    <!-- ── Asignatura ───────────────────────────────────────────────────────── -->
    <div v-if="tab === 'subject'" class="rounded-xl border border-gray-200 bg-white shadow-sm p-6 space-y-5">
      <div>
        <h2 class="text-base font-semibold text-gray-700">Añadir una asignatura</h2>
        <p class="text-sm text-gray-500 mt-0.5">¿Tu asignatura no aparece? Puedes añadirla aquí.</p>
      </div>

      <form class="space-y-4" @submit.prevent="submitSubject">
        <div class="grid gap-4 sm:grid-cols-2">
          <div class="space-y-1">
            <label :for="`${uid}-subjUniId`" class="block text-sm font-medium text-gray-700">Universidad</label>
            <select :id="`${uid}-subjUniId`" v-model="subjUniId"
              class="w-full rounded-lg border border-gray-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-purple-500">
              <option value="">Selecciona…</option>
              <option v-for="u in universities" :key="u.id" :value="u.id">{{ u.acronym }} — {{ u.name }}</option>
            </select>
          </div>
          <div class="space-y-1">
            <label :for="`${uid}-subjForm-degreeId`" class="block text-sm font-medium text-gray-700">Grado</label>
            <select :id="`${uid}-subjForm-degreeId`" v-model="subjForm.degreeId" :disabled="!subjUniId" required
              class="w-full rounded-lg border border-gray-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-purple-500 disabled:bg-gray-100 disabled:text-gray-400">
              <option value="">Selecciona…</option>
              <option v-for="d in subjDegrees" :key="d.id" :value="d.id">{{ d.name }}</option>
            </select>
          </div>
          <div class="space-y-1">
            <label :for="`${uid}-subjForm-name`" class="block text-sm font-medium text-gray-700">Nombre de la asignatura</label>
            <input :id="`${uid}-subjForm-name`" v-model="subjForm.name" required placeholder="Cálculo I"
              class="w-full rounded-lg border border-gray-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-purple-500" />
          </div>
          <div class="space-y-1">
            <label :for="`${uid}-subjForm-year`" class="block text-sm font-medium text-gray-700">Año del grado</label>
            <input :id="`${uid}-subjForm-year`" v-model.number="subjForm.year" type="number" min="1" max="6" required
              class="w-full rounded-lg border border-gray-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-purple-500" />
          </div>
        </div>

        <p v-if="subjError" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-600">{{ subjError }}</p>
        <p v-if="subjSuccess" class="rounded-lg bg-green-50 px-3 py-2 text-sm text-green-700">{{ subjSuccess }}</p>

        <button type="submit" :disabled="subjSaving || !subjForm.degreeId"
          class="rounded-lg bg-purple-700 px-5 py-2 text-sm text-white font-medium hover:bg-purple-800 transition disabled:opacity-50">
          {{ subjSaving ? 'Guardando…' : 'Añadir asignatura' }}
        </button>
      </form>
    </div>

    <!-- ── Grado ────────────────────────────────────────────────────────────── -->
    <div v-if="tab === 'degree'" class="rounded-xl border border-gray-200 bg-white shadow-sm p-6 space-y-5">
      <div>
        <h2 class="text-base font-semibold text-gray-700">Añadir un grado</h2>
        <p class="text-sm text-gray-500 mt-0.5">¿Tu grado no aparece en la lista? Añádelo aquí.</p>
      </div>

      <form class="space-y-4" @submit.prevent="submitDegree">
        <div class="grid gap-4 sm:grid-cols-2">
          <div class="space-y-1">
            <label :for="`${uid}-degUniId`" class="block text-sm font-medium text-gray-700">Universidad</label>
            <select :id="`${uid}-degUniId`" v-model="degUniId" required
              class="w-full rounded-lg border border-gray-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-purple-500">
              <option value="">Selecciona…</option>
              <option v-for="u in universities" :key="u.id" :value="u.id">{{ u.acronym }} — {{ u.name }}</option>
            </select>
          </div>
          <div class="space-y-1">
            <label :for="`${uid}-degForm-name`" class="block text-sm font-medium text-gray-700">Nombre del grado</label>
            <input :id="`${uid}-degForm-name`" v-model="degForm.name" required placeholder="Grado en…" :disabled="!degUniId"
              class="w-full rounded-lg border border-gray-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-purple-500 disabled:bg-gray-100 disabled:text-gray-400" />
          </div>
        </div>

        <p v-if="degError" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-600">{{ degError }}</p>
        <p v-if="degSuccess" class="rounded-lg bg-green-50 px-3 py-2 text-sm text-green-700">{{ degSuccess }}</p>

        <button type="submit" :disabled="degSaving || !degUniId"
          class="rounded-lg bg-purple-700 px-5 py-2 text-sm text-white font-medium hover:bg-purple-800 transition disabled:opacity-50">
          {{ degSaving ? 'Guardando…' : 'Añadir grado' }}
        </button>
      </form>
    </div>

  </div>
</template>
