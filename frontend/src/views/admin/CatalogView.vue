<script setup lang="ts">
import { ref, watch, computed, onMounted, useId } from 'vue'
import {
  listUniversities, listDegreesByUniversity, listSubjectsByDegree,
  createUniversity, updateUniversity, deleteUniversity,
  createDegree, updateDegree, deleteDegree,
  createSubject, updateSubject, deleteSubject,
  listProfessors, createProfessor, updateProfessor, deleteProfessor,
} from '../../api/professors'
import ReviewTagsPanel from '../../components/admin/ReviewTagsPanel.vue'
import type { University, Degree, Subject, Professor } from '../../types/api'

const uid = useId()

type Tab = 'universities' | 'degrees' | 'subjects' | 'professors' | 'tags'
const tab = ref<Tab>('universities')

function apiError(e: unknown): string {
  const data = (e as { response?: { data?: { detail?: string; violations?: { message: string }[] } } })?.response?.data
  if (data?.violations?.length) return data.violations.map((v) => v.message).join(' ')
  return data?.detail ?? ''
}

// ── Universidades ─────────────────────────────────────────────────────────────
const universities = ref<University[]>([])
const uniForm = ref({ name: '', acronym: '', emailDomain: '' })
const uniError = ref('')
const uniSaving = ref(false)
const uniEditId = ref<string | null>(null)
const uniEditForm = ref({ name: '', acronym: '', emailDomain: '' })
const uniEditError = ref('')
const uniEditSaving = ref(false)

async function loadUniversities() { universities.value = await listUniversities() }

async function submitUniversity() {
  uniError.value = ''
  uniSaving.value = true
  try {
    await createUniversity(uniForm.value)
    uniForm.value = { name: '', acronym: '', emailDomain: '' }
    await loadUniversities()
  } catch (e) { uniError.value = apiError(e) || 'No se pudo crear.' }
  finally { uniSaving.value = false }
}

function startUniEdit(u: University) {
  uniEditId.value = u.id
  uniEditForm.value = { name: u.name, acronym: u.acronym, emailDomain: u.emailDomain ?? '' }
  uniEditError.value = ''
}

async function saveUniEdit(u: University) {
  uniEditSaving.value = true
  uniEditError.value = ''
  try {
    const updated = await updateUniversity(u.id, uniEditForm.value)
    const idx = universities.value.findIndex(x => x.id === u.id)
    if (idx !== -1) universities.value[idx] = updated
    uniEditId.value = null
  } catch (e) { uniEditError.value = apiError(e) || 'No se pudo guardar.' }
  finally { uniEditSaving.value = false }
}

async function removeUniversity(u: University) {
  if (!confirm(`¿Eliminar la universidad "${u.name}"? Esta acción no se puede deshacer.`)) return
  try {
    await deleteUniversity(u.id)
    universities.value = universities.value.filter(x => x.id !== u.id)
  } catch (e) { alert(apiError(e) || 'No se pudo eliminar.') }
}

// ── Grados ────────────────────────────────────────────────────────────────────
const degreeUniversityId = ref('')
const degrees = ref<Degree[]>([])
const degreeForm = ref({ name: '', universityId: '' })
const degreeError = ref('')
const degreeSaving = ref(false)
const degEditIri = ref<string | null>(null)
const degEditName = ref('')
const degEditError = ref('')
const degEditSaving = ref(false)

watch(degreeUniversityId, async (id) => { degrees.value = id ? await listDegreesByUniversity(id) : [] })

async function submitDegree() {
  degreeError.value = ''
  degreeSaving.value = true
  try {
    const uni = universities.value.find(u => u.id === degreeForm.value.universityId)
    if (!uni) { degreeError.value = 'Selecciona una universidad.'; return }
    await createDegree({ name: degreeForm.value.name, university: uni['@id'] })
    degreeForm.value.name = ''
    if (degreeUniversityId.value === degreeForm.value.universityId)
      degrees.value = await listDegreesByUniversity(degreeForm.value.universityId)
  } catch (e) { degreeError.value = apiError(e) || 'No se pudo crear.' }
  finally { degreeSaving.value = false }
}

function startDegEdit(d: Degree) { degEditIri.value = d['@id']; degEditName.value = d.name; degEditError.value = '' }

async function saveDegEdit(d: Degree) {
  degEditSaving.value = true; degEditError.value = ''
  try {
    const updated = await updateDegree(d['@id'], { name: degEditName.value })
    const idx = degrees.value.findIndex(x => x.id === d.id)
    if (idx !== -1) degrees.value[idx] = updated
    degEditIri.value = null
  } catch (e) { degEditError.value = apiError(e) || 'No se pudo guardar.' }
  finally { degEditSaving.value = false }
}

async function removeDegree(d: Degree) {
  if (!confirm(`¿Eliminar el grado "${d.name}"?`)) return
  try {
    await deleteDegree(d['@id'])
    degrees.value = degrees.value.filter(x => x.id !== d.id)
  } catch (e) { alert(apiError(e) || 'No se pudo eliminar.') }
}

// ── Asignaturas ───────────────────────────────────────────────────────────────
const subjUniversityId = ref('')
const subjDegrees = ref<Degree[]>([])
const subjDegreeId = ref('')
const subjects = ref<Subject[]>([])
const subjectForm = ref({ name: '', year: 1, degreeId: '' })
const subjectError = ref('')
const subjectSaving = ref(false)
const subjEditIri = ref<string | null>(null)
const subjEditForm = ref({ name: '', year: 1 })
const subjEditError = ref('')
const subjEditSaving = ref(false)

watch(subjUniversityId, async (id) => { subjDegrees.value = id ? await listDegreesByUniversity(id) : []; subjDegreeId.value = ''; subjects.value = [] })
watch(subjDegreeId, async (id) => { subjects.value = id ? await listSubjectsByDegree(id) : [] })

async function submitSubject() {
  subjectError.value = ''
  subjectSaving.value = true
  try {
    const deg = subjDegrees.value.find(d => d.id === subjectForm.value.degreeId)
    if (!deg) { subjectError.value = 'Selecciona un grado.'; subjectSaving.value = false; return }
    await createSubject({ name: subjectForm.value.name, year: subjectForm.value.year, degree: deg['@id'] })
    subjectForm.value.name = ''
    subjectForm.value.year = 1
    if (subjDegreeId.value === subjectForm.value.degreeId)
      subjects.value = await listSubjectsByDegree(subjectForm.value.degreeId)
  } catch (e) { subjectError.value = apiError(e) || 'No se pudo crear.' }
  finally { subjectSaving.value = false }
}

function startSubjEdit(s: Subject) { subjEditIri.value = s['@id']; subjEditForm.value = { name: s.name, year: s.year }; subjEditError.value = '' }

async function saveSubjEdit(s: Subject) {
  subjEditSaving.value = true; subjEditError.value = ''
  try {
    const updated = await updateSubject(s['@id'], subjEditForm.value)
    const idx = subjects.value.findIndex(x => x.id === s.id)
    if (idx !== -1) subjects.value[idx] = updated
    subjEditIri.value = null
  } catch (e) { subjEditError.value = apiError(e) || 'No se pudo guardar.' }
  finally { subjEditSaving.value = false }
}

async function removeSubject(s: Subject) {
  if (!confirm(`¿Eliminar la asignatura "${s.name}"?`)) return
  try {
    await deleteSubject(s['@id'])
    subjects.value = subjects.value.filter(x => x.id !== s.id)
  } catch (e) { alert(apiError(e) || 'No se pudo eliminar.') }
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

async function loadProfessors() { professors.value = await listProfessors() }

const filteredProfessors = computed(() =>
  profSearch.value
    ? professors.value.filter(p => p.fullName.toLowerCase().includes(profSearch.value.toLowerCase()))
    : professors.value,
)

async function submitProfessor() {
  profError.value = ''
  profSaving.value = true
  try {
    await createProfessor({ fullName: profForm.value.fullName })
    profForm.value.fullName = ''
    await loadProfessors()
  } catch (e) { profError.value = apiError(e) || 'No se pudo crear.' }
  finally { profSaving.value = false }
}

function startEdit(p: Professor) { editingId.value = p.id; editName.value = p.fullName; editError.value = '' }
function cancelEdit() { editingId.value = null; editName.value = ''; editError.value = '' }

async function saveEdit(id: string) {
  editError.value = ''
  editSaving.value = true
  try {
    const updated = await updateProfessor(id, { fullName: editName.value })
    const idx = professors.value.findIndex(p => p.id === id)
    if (idx !== -1) professors.value[idx] = updated
    cancelEdit()
  } catch (e) { editError.value = apiError(e) || 'No se pudo guardar.' }
  finally { editSaving.value = false }
}

async function removeProfessor(p: Professor) {
  if (!confirm(`¿Eliminar al profesor "${p.fullName}" permanentemente?`)) return
  try {
    await deleteProfessor(p.id)
    professors.value = professors.value.filter(x => x.id !== p.id)
  } catch (e) { alert(apiError(e) || 'No se pudo eliminar.') }
}

watch(tab, (t) => { if (t === 'professors' && professors.value.length === 0) loadProfessors() })
onMounted(loadUniversities)
</script>

<template>
  <div class="space-y-6">
    <h1 class="text-2xl font-bold text-gray-800">Catálogo académico</h1>

    <div class="flex flex-wrap gap-1 rounded-xl bg-gray-100 p-1">
      <button
        v-for="(label, key) in { universities: 'Universidades', degrees: 'Grados', subjects: 'Asignaturas', professors: 'Profesores', tags: 'Etiquetas' }"
        :key="key"
        :class="['flex-1 rounded-lg px-2 py-2 text-sm font-medium transition', tab === key ? 'bg-white shadow text-purple-700' : 'text-gray-600 hover:text-gray-800']"
        @click="tab = key as Tab"
      >{{ label }}</button>
    </div>

    <!-- ── Universidades ───────────────────────────────────────────────────── -->
    <div v-if="tab === 'universities'" class="space-y-6">
      <div class="rounded-xl border border-gray-200 bg-white shadow-sm p-6 space-y-4">
        <h2 class="text-base font-semibold text-gray-700">Nueva universidad</h2>
        <form class="grid gap-3 sm:grid-cols-3" @submit.prevent="submitUniversity">
          <div class="space-y-1">
            <label :for="`${uid}-uniForm-name`" class="block text-sm font-medium text-gray-700">Nombre</label>
            <input :id="`${uid}-uniForm-name`" v-model="uniForm.name" required placeholder="Universidad de…"
              class="w-full rounded-lg border border-gray-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-purple-500" />
          </div>
          <div class="space-y-1">
            <label :for="`${uid}-uniForm-acronym`" class="block text-sm font-medium text-gray-700">Acrónimo</label>
            <input :id="`${uid}-uniForm-acronym`" v-model="uniForm.acronym" required placeholder="UXX"
              class="w-full rounded-lg border border-gray-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-purple-500" />
          </div>
          <div class="space-y-1">
            <label :for="`${uid}-uniForm-emailDomain`" class="block text-sm font-medium text-gray-700">Dominio email</label>
            <input :id="`${uid}-uniForm-emailDomain`" v-model="uniForm.emailDomain" required placeholder="alumnos.uni.es"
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
            <tr><th class="px-4 py-3">Nombre</th><th class="px-4 py-3">Acrónimo</th><th class="px-4 py-3"></th></tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <template v-for="u in universities" :key="u.id">
              <tr v-if="uniEditId !== u.id" class="hover:bg-gray-50">
                <td class="px-4 py-3 text-gray-800">{{ u.name }}</td>
                <td class="px-4 py-3 text-gray-500">{{ u.acronym }}</td>
                <td class="px-4 py-3 text-right space-x-2">
                  <button @click="startUniEdit(u)"
                    class="rounded-lg border border-gray-300 px-3 py-1 text-xs text-gray-600 hover:border-purple-400 hover:text-purple-700 transition">Editar</button>
                  <button @click="removeUniversity(u)"
                    class="rounded-lg border border-red-200 px-3 py-1 text-xs text-red-600 hover:bg-red-50 transition">Eliminar</button>
                </td>
              </tr>
              <tr v-else class="bg-purple-50">
                <td class="px-4 py-3" colspan="3">
                  <div class="grid gap-2 sm:grid-cols-3 items-end">
                    <input v-model="uniEditForm.name" placeholder="Nombre" aria-label="Nombre" class="rounded-lg border border-purple-300 px-3 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-purple-500" />
                    <input v-model="uniEditForm.acronym" placeholder="Acrónimo" aria-label="Acrónimo" class="rounded-lg border border-purple-300 px-3 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-purple-500" />
                    <input v-model="uniEditForm.emailDomain" placeholder="Dominio email" aria-label="Dominio email" class="rounded-lg border border-purple-300 px-3 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-purple-500" />
                    <div class="sm:col-span-3 flex gap-2 items-center">
                      <button @click="saveUniEdit(u)" :disabled="uniEditSaving"
                        class="rounded-lg bg-purple-700 px-3 py-1.5 text-xs text-white hover:bg-purple-800 transition disabled:opacity-50">{{ uniEditSaving ? '…' : 'Guardar' }}</button>
                      <button @click="uniEditId = null" class="rounded-lg border border-gray-300 px-3 py-1.5 text-xs text-gray-600 hover:bg-gray-100 transition">Cancelar</button>
                      <span v-if="uniEditError" class="text-xs text-red-600">{{ uniEditError }}</span>
                    </div>
                  </div>
                </td>
              </tr>
            </template>
            <tr v-if="universities.length === 0">
              <td colspan="3" class="px-4 py-6 text-center text-gray-400">Sin universidades.</td>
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
            <label :for="`${uid}-degreeForm-universityId`" class="block text-sm font-medium text-gray-700">Universidad</label>
            <select :id="`${uid}-degreeForm-universityId`" v-model="degreeForm.universityId" required
              class="w-full rounded-lg border border-gray-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-purple-500">
              <option value="">Selecciona…</option>
              <option v-for="u in universities" :key="u.id" :value="u.id">{{ u.name }}</option>
            </select>
          </div>
          <div class="space-y-1">
            <label :for="`${uid}-degreeForm-name`" class="block text-sm font-medium text-gray-700">Nombre del grado</label>
            <input :id="`${uid}-degreeForm-name`" v-model="degreeForm.name" required placeholder="Grado en…"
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
          <label :for="`${uid}-degreeUniversityId`" class="block text-sm font-medium text-gray-700">Filtrar por universidad</label>
          <select :id="`${uid}-degreeUniversityId`" v-model="degreeUniversityId"
            class="w-full max-w-sm rounded-lg border border-gray-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-purple-500">
            <option value="">Todas</option>
            <option v-for="u in universities" :key="u.id" :value="u.id">{{ u.name }}</option>
          </select>
        </div>
        <table class="w-full text-sm">
          <thead class="bg-gray-50 text-left text-xs font-medium text-gray-500 uppercase tracking-wide">
            <tr><th class="px-4 py-3">Nombre</th><th class="px-4 py-3"></th></tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <template v-for="d in degrees" :key="d.id">
              <tr v-if="degEditIri !== d['@id']" class="hover:bg-gray-50">
                <td class="px-4 py-3 text-gray-800">{{ d.name }}</td>
                <td class="px-4 py-3 text-right space-x-2">
                  <button @click="startDegEdit(d)"
                    class="rounded-lg border border-gray-300 px-3 py-1 text-xs text-gray-600 hover:border-purple-400 hover:text-purple-700 transition">Editar</button>
                  <button @click="removeDegree(d)"
                    class="rounded-lg border border-red-200 px-3 py-1 text-xs text-red-600 hover:bg-red-50 transition">Eliminar</button>
                </td>
              </tr>
              <tr v-else class="bg-purple-50">
                <td class="px-4 py-3" colspan="2">
                  <div class="flex items-center gap-2">
                    <input v-model="degEditName" aria-label="Nombre del grado"
                      class="flex-1 rounded-lg border border-purple-300 px-3 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-purple-500" />
                    <button @click="saveDegEdit(d)" :disabled="degEditSaving"
                      class="rounded-lg bg-purple-700 px-3 py-1.5 text-xs text-white hover:bg-purple-800 transition disabled:opacity-50">{{ degEditSaving ? '…' : 'Guardar' }}</button>
                    <button @click="degEditIri = null"
                      class="rounded-lg border border-gray-300 px-3 py-1.5 text-xs text-gray-600 hover:bg-gray-100 transition">Cancelar</button>
                    <span v-if="degEditError" class="text-xs text-red-600">{{ degEditError }}</span>
                  </div>
                </td>
              </tr>
            </template>
            <tr v-if="degreeUniversityId && degrees.length === 0">
              <td colspan="2" class="px-4 py-6 text-center text-gray-400">Sin grados para esta universidad.</td>
            </tr>
            <tr v-if="!degreeUniversityId">
              <td colspan="2" class="px-4 py-4 text-center text-gray-400 text-xs">Selecciona una universidad para ver sus grados.</td>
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
            <label :for="`${uid}-subjUniversityId`" class="block text-sm font-medium text-gray-700">Universidad</label>
            <select :id="`${uid}-subjUniversityId`" v-model="subjUniversityId"
              class="w-full rounded-lg border border-gray-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-purple-500">
              <option value="">Selecciona…</option>
              <option v-for="u in universities" :key="u.id" :value="u.id">{{ u.name }}</option>
            </select>
          </div>
          <div class="space-y-1">
            <label :for="`${uid}-subjectForm-degreeId`" class="block text-sm font-medium text-gray-700">Grado</label>
            <select :id="`${uid}-subjectForm-degreeId`" v-model="subjectForm.degreeId" :disabled="!subjUniversityId" required
              class="w-full rounded-lg border border-gray-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-purple-500 disabled:bg-gray-100 disabled:text-gray-400">
              <option value="">Selecciona…</option>
              <option v-for="d in subjDegrees" :key="d.id" :value="d.id">{{ d.name }}</option>
            </select>
          </div>
          <div class="space-y-1">
            <label :for="`${uid}-subjectForm-name`" class="block text-sm font-medium text-gray-700">Nombre</label>
            <input :id="`${uid}-subjectForm-name`" v-model="subjectForm.name" required placeholder="Nombre de la asignatura"
              class="w-full rounded-lg border border-gray-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-purple-500" />
          </div>
          <div class="space-y-1">
            <label :for="`${uid}-subjectForm-year`" class="block text-sm font-medium text-gray-700">Año</label>
            <input :id="`${uid}-subjectForm-year`" v-model.number="subjectForm.year" type="number" min="1" max="6" required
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
            <label :for="`${uid}-subjUniversityId-2`" class="block text-sm font-medium text-gray-700">Filtrar por universidad</label>
            <select :id="`${uid}-subjUniversityId-2`" v-model="subjUniversityId"
              class="w-full rounded-lg border border-gray-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-purple-500">
              <option value="">Selecciona…</option>
              <option v-for="u in universities" :key="u.id" :value="u.id">{{ u.name }}</option>
            </select>
          </div>
          <div class="space-y-1">
            <label :for="`${uid}-subjDegreeId`" class="block text-sm font-medium text-gray-700">Filtrar por grado</label>
            <select :id="`${uid}-subjDegreeId`" v-model="subjDegreeId" :disabled="!subjUniversityId"
              class="w-full rounded-lg border border-gray-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-purple-500 disabled:bg-gray-100 disabled:text-gray-400">
              <option value="">Todos</option>
              <option v-for="d in subjDegrees" :key="d.id" :value="d.id">{{ d.name }}</option>
            </select>
          </div>
        </div>
        <table class="w-full text-sm">
          <thead class="bg-gray-50 text-left text-xs font-medium text-gray-500 uppercase tracking-wide">
            <tr><th class="px-4 py-3">Nombre</th><th class="px-4 py-3">Año</th><th class="px-4 py-3"></th></tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <template v-for="s in subjects" :key="s.id">
              <tr v-if="subjEditIri !== s['@id']" class="hover:bg-gray-50">
                <td class="px-4 py-3 text-gray-800">{{ s.name }}</td>
                <td class="px-4 py-3 text-gray-500">{{ s.year }}º</td>
                <td class="px-4 py-3 text-right space-x-2">
                  <button @click="startSubjEdit(s)"
                    class="rounded-lg border border-gray-300 px-3 py-1 text-xs text-gray-600 hover:border-purple-400 hover:text-purple-700 transition">Editar</button>
                  <button @click="removeSubject(s)"
                    class="rounded-lg border border-red-200 px-3 py-1 text-xs text-red-600 hover:bg-red-50 transition">Eliminar</button>
                </td>
              </tr>
              <tr v-else class="bg-purple-50">
                <td class="px-4 py-3" colspan="3">
                  <div class="flex items-center gap-2 flex-wrap">
                    <input v-model="subjEditForm.name" placeholder="Nombre" aria-label="Nombre"
                      class="flex-1 min-w-40 rounded-lg border border-purple-300 px-3 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-purple-500" />
                    <input v-model.number="subjEditForm.year" type="number" min="1" max="6" placeholder="Año" aria-label="Año"
                      class="w-16 rounded-lg border border-purple-300 px-3 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-purple-500" />
                    <button @click="saveSubjEdit(s)" :disabled="subjEditSaving"
                      class="rounded-lg bg-purple-700 px-3 py-1.5 text-xs text-white hover:bg-purple-800 transition disabled:opacity-50">{{ subjEditSaving ? '…' : 'Guardar' }}</button>
                    <button @click="subjEditIri = null"
                      class="rounded-lg border border-gray-300 px-3 py-1.5 text-xs text-gray-600 hover:bg-gray-100 transition">Cancelar</button>
                    <span v-if="subjEditError" class="text-xs text-red-600">{{ subjEditError }}</span>
                  </div>
                </td>
              </tr>
            </template>
            <tr v-if="subjDegreeId && subjects.length === 0">
              <td colspan="3" class="px-4 py-6 text-center text-gray-400">Sin asignaturas para este grado.</td>
            </tr>
            <tr v-if="!subjDegreeId">
              <td colspan="3" class="px-4 py-4 text-center text-gray-400 text-xs">Selecciona universidad y grado para ver las asignaturas.</td>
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
            <label :for="`${uid}-profForm-fullName`" class="block text-sm font-medium text-gray-700">Nombre completo</label>
            <input :id="`${uid}-profForm-fullName`" v-model="profForm.fullName" required placeholder="Nombre Apellido"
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
          <input v-model="profSearch" placeholder="Buscar por nombre…" aria-label="Buscar por nombre"
            class="w-full max-w-sm rounded-lg border border-gray-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-purple-500" />
        </div>
        <table class="w-full text-sm">
          <thead class="bg-gray-50 text-left text-xs font-medium text-gray-500 uppercase tracking-wide">
            <tr><th class="px-4 py-3">Nombre</th><th class="px-4 py-3">Estado</th><th class="px-4 py-3">Reseñas</th><th class="px-4 py-3"></th></tr>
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
                <td class="px-4 py-3 text-right space-x-2">
                  <button @click="startEdit(p)"
                    class="rounded-lg border border-gray-300 px-3 py-1 text-xs text-gray-600 hover:border-purple-400 hover:text-purple-700 transition">Editar</button>
                  <button @click="removeProfessor(p)"
                    class="rounded-lg border border-red-200 px-3 py-1 text-xs text-red-600 hover:bg-red-50 transition">Eliminar</button>
                </td>
              </tr>
              <tr v-else class="bg-purple-50">
                <td class="px-4 py-3" colspan="4">
                  <div class="flex items-center gap-3">
                    <input v-model="editName" required aria-label="Nombre del profesor"
                      class="flex-1 rounded-lg border border-purple-300 px-3 py-1.5 text-sm focus:outline-none focus:ring-2 focus:ring-purple-500" />
                    <button @click="saveEdit(p.id)" :disabled="editSaving"
                      class="rounded-lg bg-purple-700 px-3 py-1.5 text-xs text-white hover:bg-purple-800 transition disabled:opacity-50">{{ editSaving ? '…' : 'Guardar' }}</button>
                    <button @click="cancelEdit()"
                      class="rounded-lg border border-gray-300 px-3 py-1.5 text-xs text-gray-600 hover:bg-gray-100 transition">Cancelar</button>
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

    <!-- ── Etiquetas ────────────────────────────────────────────────────── -->
    <ReviewTagsPanel v-if="tab === 'tags'" />
  </div>
</template>
