<script setup lang="ts">
import { ref, watch, computed, onMounted } from 'vue'
import {
  listUniversities,
  listDegreesByUniversity,
  listSubjectsByDegree,
  createUniversity,
  createDegree,
  createSubject,
  listProfessors,
  createProfessor,
  updateProfessor,
} from '../../api/professors'
import type { University, Degree, Subject, Professor } from '../../types/api'

type Tab = 'universities' | 'degrees' | 'subjects' | 'professors'
const tab = ref<Tab>('universities')

// ── Universidades ────────────────────────────────────────────────────────────
const universities = ref<University[]>([])
const uniForm = ref({ name: '', acronym: '', emailDomain: '' })
const uniError = ref('')
const uniSaving = ref(false)

async function loadUniversities() {
  universities.value = await listUniversities()
}

async function submitUniversity() {
  uniError.value = ''
  uniSaving.value = true
  try {
    await createUniversity(uniForm.value)
    uniForm.value = { name: '', acronym: '', emailDomain: '' }
    await loadUniversities()
  } catch (e: unknown) {
    uniError.value = apiError(e) || 'No se pudo crear la universidad.'
  } finally {
    uniSaving.value = false
  }
}

// ── Grados ───────────────────────────────────────────────────────────────────
const degreeUniversityId = ref('')
const degrees = ref<Degree[]>([])
const degreeForm = ref({ name: '', universityId: '' })
const degreeError = ref('')
const degreeSaving = ref(false)

watch(degreeUniversityId, async (id) => {
  degrees.value = id ? await listDegreesByUniversity(id) : []
})

async function submitDegree() {
  degreeError.value = ''
  degreeSaving.value = true
  try {
    const uni = universities.value.find((u) => u.id === degreeForm.value.universityId)
    if (!uni) { degreeError.value = 'Selecciona una universidad.'; return }
    await createDegree({ name: degreeForm.value.name, university: uni['@id'] })
    degreeForm.value.name = ''
    if (degreeUniversityId.value === degreeForm.value.universityId) {
      degrees.value = await listDegreesByUniversity(degreeForm.value.universityId)
    }
  } catch (e: unknown) {
    degreeError.value = apiError(e) || 'No se pudo crear el grado.'
  } finally {
    degreeSaving.value = false
  }
}

// ── Asignaturas ───────────────────────────────────────────────────────────────
const subjUniversityId = ref('')
const subjDegrees = ref<Degree[]>([])
const subjDegreeId = ref('')
const subjects = ref<Subject[]>([])
const subjectForm = ref({ name: '', year: 1, degreeId: '' })
const subjectError = ref('')
const subjectSaving = ref(false)

watch(subjUniversityId, async (id) => {
  subjDegrees.value = id ? await listDegreesByUniversity(id) : []
  subjDegreeId.value = ''
  subjects.value = []
})

watch(subjDegreeId, async (id) => {
  subjects.value = id ? await listSubjectsByDegree(id) : []
})

async function submitSubject() {
  subjectError.value = ''
  subjectSaving.value = true
  try {
    const deg = subjDegrees.value.find((d) => d.id === subjectForm.value.degreeId)
    if (!deg) { subjectError.value = 'Selecciona un grado.'; subjectSaving.value = false; return }
    await createSubject({ name: subjectForm.value.name, year: subjectForm.value.year, degree: deg['@id'] })
    subjectForm.value.name = ''
    subjectForm.value.year = 1
    if (subjDegreeId.value === subjectForm.value.degreeId) {
      subjects.value = await listSubjectsByDegree(subjectForm.value.degreeId)
    }
  } catch (e: unknown) {
    subjectError.value = apiError(e) || 'No se pudo crear la asignatura.'
  } finally {
    subjectSaving.value = false
  }
}

// ── Profesores ────────────────────────────────────────────────────────────────
const professors = ref<Professor[]>([])
const profForm = ref({ fullName: '' })
const profError = ref('')
const profSaving = ref(false)
const profSearch = ref('')
const editingId = ref<string | null>(null)
const editName = ref('')
const editError = ref('')
const editSaving = ref(false)

async function loadProfessors() {
  professors.value = await listProfessors()
}

const filteredProfessors = computed(() =>
  profSearch.value
    ? professors.value.filter((p) =>
        p.fullName.toLowerCase().includes(profSearch.value.toLowerCase()),
      )
    : professors.value,
)

async function submitProfessor() {
  profError.value = ''
  profSaving.value = true
  try {
    await createProfessor({ fullName: profForm.value.fullName })
    profForm.value.fullName = ''
    await loadProfessors()
  } catch (e: unknown) {
    profError.value = apiError(e) || 'No se pudo crear el profesor.'
  } finally {
    profSaving.value = false
  }
}

function startEdit(prof: Professor) {
  editingId.value = prof.id
  editName.value = prof.fullName
  editError.value = ''
}

function cancelEdit() {
  editingId.value = null
  editName.value = ''
  editError.value = ''
}

async function saveEdit(id: string) {
  editError.value = ''
  editSaving.value = true
  try {
    const updated = await updateProfessor(id, { fullName: editName.value })
    const idx = professors.value.findIndex((p) => p.id === id)
    if (idx !== -1) professors.value[idx] = updated
    cancelEdit()
  } catch (e: unknown) {
    editError.value = apiError(e) || 'No se pudo guardar.'
  } finally {
    editSaving.value = false
  }
}

// ── Utilidad ─────────────────────────────────────────────────────────────────
function apiError(e: unknown): string {
  const data = (e as { response?: { data?: { detail?: string; violations?: { message: string }[] } } })?.response?.data
  if (data?.violations?.length) return data.violations.map((v) => v.message).join(' ')
  return data?.detail ?? ''
}

watch(tab, (t) => { if (t === 'professors' && professors.value.length === 0) loadProfessors() })

onMounted(loadUniversities)
</script>

<template>
  <div class="space-y-6">
    <h1 class="text-2xl font-bold text-gray-800">Catálogo académico</h1>

    <!-- Tabs -->
    <div class="flex gap-1 rounded-xl bg-gray-100 p-1">
      <button
        v-for="(label, key) in { universities: 'Universidades', degrees: 'Grados', subjects: 'Asignaturas', professors: 'Profesores' }"
        :key="key"
        :class="['flex-1 rounded-lg py-2 text-sm font-medium transition',
          tab === key ? 'bg-white shadow text-purple-700' : 'text-gray-600 hover:text-gray-800']"
        @click="tab = key as Tab"
      >{{ label }}</button>
    </div>

    <!-- ── Universidades ──────────────────────────────────────────────────── -->
    <div v-if="tab === 'universities'" class="space-y-6">

      <div class="rounded-xl border border-gray-200 bg-white shadow-sm p-6 space-y-4">
        <h2 class="text-base font-semibold text-gray-700">Nueva universidad</h2>
        <form class="grid gap-3 sm:grid-cols-3" @submit.prevent="submitUniversity">
          <div class="space-y-1">
            <label class="block text-sm font-medium text-gray-700">Nombre</label>
            <input v-model="uniForm.name" required placeholder="Universidad de…"
              class="w-full rounded-lg border border-gray-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-purple-500" />
          </div>
          <div class="space-y-1">
            <label class="block text-sm font-medium text-gray-700">Acrónimo</label>
            <input v-model="uniForm.acronym" required placeholder="UXX"
              class="w-full rounded-lg border border-gray-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-purple-500" />
          </div>
          <div class="space-y-1">
            <label class="block text-sm font-medium text-gray-700">Dominio email</label>
            <input v-model="uniForm.emailDomain" required placeholder="alumnos.uni.es"
              class="w-full rounded-lg border border-gray-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-purple-500" />
          </div>
          <p v-if="uniError" class="sm:col-span-3 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-600">{{ uniError }}</p>
          <div class="sm:col-span-3">
            <button type="submit" :disabled="uniSaving"
              class="rounded-lg bg-purple-700 px-4 py-2 text-sm text-white font-medium hover:bg-purple-800 transition disabled:opacity-50">
              {{ uniSaving ? 'Guardando…' : 'Añadir universidad' }}
            </button>
          </div>
        </form>
      </div>

      <div class="rounded-xl border border-gray-200 bg-white shadow-sm overflow-hidden">
        <table class="w-full text-sm">
          <thead class="bg-gray-50 text-left text-xs font-medium text-gray-500 uppercase tracking-wide">
            <tr>
              <th class="px-4 py-3">Nombre</th>
              <th class="px-4 py-3">Acrónimo</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <tr v-for="u in universities" :key="u.id" class="hover:bg-gray-50">
              <td class="px-4 py-3 text-gray-800">{{ u.name }}</td>
              <td class="px-4 py-3 text-gray-500">{{ u.acronym }}</td>
            </tr>
            <tr v-if="universities.length === 0">
              <td colspan="2" class="px-4 py-6 text-center text-gray-400">Sin universidades.</td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- ── Grados ─────────────────────────────────────────────────────────── -->
    <div v-if="tab === 'degrees'" class="space-y-6">

      <div class="rounded-xl border border-gray-200 bg-white shadow-sm p-6 space-y-4">
        <h2 class="text-base font-semibold text-gray-700">Nuevo grado</h2>
        <form class="grid gap-3 sm:grid-cols-2" @submit.prevent="submitDegree">
          <div class="space-y-1">
            <label class="block text-sm font-medium text-gray-700">Universidad</label>
            <select v-model="degreeForm.universityId" required
              class="w-full rounded-lg border border-gray-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-purple-500">
              <option value="">Selecciona…</option>
              <option v-for="u in universities" :key="u.id" :value="u.id">{{ u.name }}</option>
            </select>
          </div>
          <div class="space-y-1">
            <label class="block text-sm font-medium text-gray-700">Nombre del grado</label>
            <input v-model="degreeForm.name" required placeholder="Grado en…"
              class="w-full rounded-lg border border-gray-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-purple-500" />
          </div>
          <p v-if="degreeError" class="sm:col-span-2 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-600">{{ degreeError }}</p>
          <div class="sm:col-span-2">
            <button type="submit" :disabled="degreeSaving"
              class="rounded-lg bg-purple-700 px-4 py-2 text-sm text-white font-medium hover:bg-purple-800 transition disabled:opacity-50">
              {{ degreeSaving ? 'Guardando…' : 'Añadir grado' }}
            </button>
          </div>
        </form>
      </div>

      <div class="rounded-xl border border-gray-200 bg-white shadow-sm p-5 space-y-3">
        <div class="space-y-1">
          <label class="block text-sm font-medium text-gray-700">Filtrar por universidad</label>
          <select v-model="degreeUniversityId"
            class="w-full max-w-sm rounded-lg border border-gray-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-purple-500">
            <option value="">Todas</option>
            <option v-for="u in universities" :key="u.id" :value="u.id">{{ u.name }}</option>
          </select>
        </div>
        <table class="w-full text-sm">
          <thead class="bg-gray-50 text-left text-xs font-medium text-gray-500 uppercase tracking-wide">
            <tr><th class="px-4 py-3">Nombre</th></tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <tr v-for="d in degrees" :key="d.id" class="hover:bg-gray-50">
              <td class="px-4 py-3 text-gray-800">{{ d.name }}</td>
            </tr>
            <tr v-if="degreeUniversityId && degrees.length === 0">
              <td class="px-4 py-6 text-center text-gray-400">Sin grados para esta universidad.</td>
            </tr>
            <tr v-if="!degreeUniversityId">
              <td class="px-4 py-4 text-center text-gray-400 text-xs">Selecciona una universidad para ver sus grados.</td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- ── Asignaturas ────────────────────────────────────────────────────── -->
    <div v-if="tab === 'subjects'" class="space-y-6">

      <div class="rounded-xl border border-gray-200 bg-white shadow-sm p-6 space-y-4">
        <h2 class="text-base font-semibold text-gray-700">Nueva asignatura</h2>
        <form class="grid gap-3 sm:grid-cols-2" @submit.prevent="submitSubject">
          <div class="space-y-1">
            <label class="block text-sm font-medium text-gray-700">Universidad</label>
            <select v-model="subjUniversityId"
              class="w-full rounded-lg border border-gray-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-purple-500">
              <option value="">Selecciona…</option>
              <option v-for="u in universities" :key="u.id" :value="u.id">{{ u.name }}</option>
            </select>
          </div>
          <div class="space-y-1">
            <label class="block text-sm font-medium text-gray-700">Grado</label>
            <select v-model="subjectForm.degreeId" :disabled="!subjUniversityId" required
              class="w-full rounded-lg border border-gray-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-purple-500 disabled:bg-gray-100 disabled:text-gray-400">
              <option value="">Selecciona…</option>
              <option v-for="d in subjDegrees" :key="d.id" :value="d.id">{{ d.name }}</option>
            </select>
          </div>
          <div class="space-y-1">
            <label class="block text-sm font-medium text-gray-700">Nombre</label>
            <input v-model="subjectForm.name" required placeholder="Nombre de la asignatura"
              class="w-full rounded-lg border border-gray-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-purple-500" />
          </div>
          <div class="space-y-1">
            <label class="block text-sm font-medium text-gray-700">Año</label>
            <input v-model.number="subjectForm.year" type="number" min="1" max="6" required
              class="w-full rounded-lg border border-gray-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-purple-500" />
          </div>
          <p v-if="subjectError" class="sm:col-span-2 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-600">{{ subjectError }}</p>
          <div class="sm:col-span-2">
            <button type="submit" :disabled="subjectSaving"
              class="rounded-lg bg-purple-700 px-4 py-2 text-sm text-white font-medium hover:bg-purple-800 transition disabled:opacity-50">
              {{ subjectSaving ? 'Guardando…' : 'Añadir asignatura' }}
            </button>
          </div>
        </form>
      </div>

      <div class="rounded-xl border border-gray-200 bg-white shadow-sm p-5 space-y-3">
        <div class="grid gap-3 sm:grid-cols-2">
          <div class="space-y-1">
            <label class="block text-sm font-medium text-gray-700">Filtrar por universidad</label>
            <select v-model="subjUniversityId"
              class="w-full rounded-lg border border-gray-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-purple-500">
              <option value="">Selecciona…</option>
              <option v-for="u in universities" :key="u.id" :value="u.id">{{ u.name }}</option>
            </select>
          </div>
          <div class="space-y-1">
            <label class="block text-sm font-medium text-gray-700">Filtrar por grado</label>
            <select v-model="subjDegreeId" :disabled="!subjUniversityId"
              class="w-full rounded-lg border border-gray-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-purple-500 disabled:bg-gray-100 disabled:text-gray-400">
              <option value="">Todos</option>
              <option v-for="d in subjDegrees" :key="d.id" :value="d.id">{{ d.name }}</option>
            </select>
          </div>
        </div>
        <table class="w-full text-sm">
          <thead class="bg-gray-50 text-left text-xs font-medium text-gray-500 uppercase tracking-wide">
            <tr>
              <th class="px-4 py-3">Nombre</th>
              <th class="px-4 py-3">Año</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <tr v-for="s in subjects" :key="s.id" class="hover:bg-gray-50">
              <td class="px-4 py-3 text-gray-800">{{ s.name }}</td>
              <td class="px-4 py-3 text-gray-500">{{ s.year }}º</td>
            </tr>
            <tr v-if="subjDegreeId && subjects.length === 0">
              <td colspan="2" class="px-4 py-6 text-center text-gray-400">Sin asignaturas para este grado.</td>
            </tr>
            <tr v-if="!subjDegreeId">
              <td colspan="2" class="px-4 py-4 text-center text-gray-400 text-xs">Selecciona universidad y grado para ver las asignaturas.</td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- ── Profesores ───────────────────────────────────────────────────── -->
    <div v-if="tab === 'professors'" class="space-y-6">

      <div class="rounded-xl border border-gray-200 bg-white shadow-sm p-6 space-y-4">
        <h2 class="text-base font-semibold text-gray-700">Nuevo profesor</h2>
        <form class="flex gap-3 items-end" @submit.prevent="submitProfessor">
          <div class="flex-1 space-y-1">
            <label class="block text-sm font-medium text-gray-700">Nombre completo</label>
            <input v-model="profForm.fullName" required placeholder="Nombre Apellido"
              class="w-full rounded-lg border border-gray-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-purple-500" />
          </div>
          <button type="submit" :disabled="profSaving"
            class="rounded-lg bg-purple-700 px-4 py-2 text-sm text-white font-medium hover:bg-purple-800 transition disabled:opacity-50">
            {{ profSaving ? 'Guardando…' : 'Añadir' }}
          </button>
        </form>
        <p v-if="profError" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-600">{{ profError }}</p>
      </div>

      <div class="rounded-xl border border-gray-200 bg-white shadow-sm overflow-hidden">
        <div class="p-4 border-b border-gray-100">
          <input v-model="profSearch" placeholder="Buscar por nombre…"
            class="w-full max-w-sm rounded-lg border border-gray-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-purple-500" />
        </div>
        <table class="w-full text-sm">
          <thead class="bg-gray-50 text-left text-xs font-medium text-gray-500 uppercase tracking-wide">
            <tr>
              <th class="px-4 py-3">Nombre</th>
              <th class="px-4 py-3">Estado</th>
              <th class="px-4 py-3">Reseñas</th>
              <th class="px-4 py-3"></th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <template v-for="p in filteredProfessors" :key="p.id">
              <tr v-if="editingId !== p.id" class="hover:bg-gray-50">
                <td class="px-4 py-3 text-gray-800">{{ p.fullName }}</td>
                <td class="px-4 py-3">
                  <span :class="['rounded-full px-2 py-0.5 text-xs font-medium',
                    p.status === 'published' ? 'bg-green-100 text-green-700' :
                    p.status === 'hidden'    ? 'bg-gray-100 text-gray-500' :
                    p.status === 'rejected'  ? 'bg-red-100 text-red-600' :
                                               'bg-yellow-100 text-yellow-700']">
                    {{ p.status }}
                  </span>
                </td>
                <td class="px-4 py-3 text-gray-500">{{ p.reviewCount }}</td>
                <td class="px-4 py-3 text-right">
                  <button @click="startEdit(p)"
                    class="rounded-lg border border-gray-300 px-3 py-1 text-xs text-gray-600 hover:border-purple-400 hover:text-purple-700 transition">
                    Editar
                  </button>
                </td>
              </tr>
              <tr v-else class="bg-purple-50">
                <td class="px-4 py-3" colspan="4">
                  <div class="flex items-center gap-3">
                    <input v-model="editName" required
                      class="flex-1 rounded-lg border border-purple-300 px-3 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-purple-500" />
                    <button @click="saveEdit(p.id)" :disabled="editSaving"
                      class="rounded-lg bg-purple-700 px-3 py-1.5 text-xs text-white hover:bg-purple-800 transition disabled:opacity-50">
                      {{ editSaving ? '…' : 'Guardar' }}
                    </button>
                    <button @click="cancelEdit()"
                      class="rounded-lg border border-gray-300 px-3 py-1.5 text-xs text-gray-600 hover:bg-gray-100 transition">
                      Cancelar
                    </button>
                    <span v-if="editError" class="text-xs text-red-600">{{ editError }}</span>
                  </div>
                </td>
              </tr>
            </template>
            <tr v-if="filteredProfessors.length === 0">
              <td colspan="4" class="px-4 py-6 text-center text-gray-400">Sin resultados.</td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

  </div>
</template>
