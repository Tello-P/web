<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { getProfessor, getProfessorSummary } from '../../api/professors'
import { submitReport, type ReportTarget } from '../../api/users'
import ErrorPage from '../../components/layout/ErrorPage.vue'
import ProfessorReport from '../../components/professor/ProfessorReport.vue'
import ProfessorReviews from '../../components/professor/ProfessorReviews.vue'
import UnpublishedProfessor from '../../components/professor/UnpublishedProfessor.vue'
import ReportDialog from '../../components/review/ReportDialog.vue'
import LoadError from '../../components/ui/LoadError.vue'
import LoadingNote from '../../components/ui/LoadingNote.vue'
import { setPageTitle } from '../../composables/usePage'
import type { Professor } from '../../types/api'
import type { ProfessorSummary, ReportInput } from '../../types/ratings'
import { errorMessage, errorStatus } from '../../utils/errors'
import { idOf } from '../../utils/iri'

const { id } = defineProps<{ id: string }>()
const route = useRoute()
const router = useRouter()

const professor = ref<Professor | null>(null)
const summary = ref<ProfessorSummary | null>(null)
const state = ref<'loading' | 'ready' | 'missing' | 'failed'>('loading')
let run = 0

const missingAsNull = (e: unknown) => { if (errorStatus(e) === 404) return null; throw e }

async function load() {
  const mine = ++run
  state.value = 'loading'
  try {
    const [found, figures] = await Promise.all([
      getProfessor(id).catch(missingAsNull),
      getProfessorSummary(id).catch(missingAsNull),
    ])
    if (mine !== run) return
    professor.value = found
    summary.value = figures
    state.value = found ? 'ready' : 'missing'
    setPageTitle(found ? found.fullName : 'Docente no disponible')
  } catch {
    if (mine === run) state.value = 'failed'
  }
}
watch(() => id, load, { immediate: true })

// La pestaña abierta va en la dirección: se puede enviar «Elena en Cálculo I».
const OVERALL = 'conjunto'
const tab = computed({
  get: () => {
    const wanted = route.query.asignatura
    if (wanted === OVERALL) return OVERALL
    return summary.value?.subjects.find((s) => idOf(s.professorSubject) === wanted)?.professorSubject
  },
  set: (value) => { router.replace({ query: { ...route.query, asignatura: value ? idOf(value) : undefined } }) },
})
const published = computed(() => (summary.value?.subjects ?? []).filter((s) => s.published)
  .map((s) => ({ id: idOf(s.professorSubject), name: s.subject.name })))

const reporting = ref(false)
const review = ref<string | null>(null)
const status = ref<'idle' | 'sending' | 'done' | 'error'>('idle')
const reportError = ref<string>()
const targets = computed(() => review.value ? [] : [
  { value: 'professor', text: 'En el nombre o la ficha' },
  ...(summary.value?.subjects ?? []).map((s) => ({ value: `subject:${s.subject.id}`, text: `En la asignatura ${s.subject.name}` })),
])

function openReport(publicId: string | null) {
  review.value = publicId
  status.value = 'idle'
  reporting.value = true
}

async function sendReport(input: ReportInput, target: string | null) {
  status.value = 'sending'
  const about: ReportTarget = review.value ? { review: review.value }
    : target?.startsWith('subject:') ? { subject: `/api/subjects/${target.slice(8)}` }
      : { professor: `/api/professors/${id}` }
  try {
    await submitReport(about, input)
    status.value = 'done'
    // El aviso público lo decide el servidor: se vuelve a preguntar.
    summary.value = await getProfessorSummary(id).catch(() => summary.value)
  } catch (e) {
    reportError.value = errorMessage(e, 'Lo que has escrito sigue aquí. Vuelve a intentarlo.')
    status.value = 'error'
  }
}
</script>

<template>
  <div v-if="state === 'loading'" class="page py-16"><LoadingNote text="Cargando la ficha…" /></div>
  <div v-else-if="state === 'failed'" class="page py-16"><h1 class="sr-only">Ficha de docente</h1><LoadError text="No se ha podido cargar la ficha." @retry="load" /></div>
  <!-- Nunca decir por qué: sería un dato de esa persona. -->
  <ErrorPage v-else-if="state === 'missing' || !professor" title="Docente no disponible">
    <p>No hay ninguna ficha pública en esta dirección. Búscala por su nombre.</p>
  </ErrorPage>
  <UnpublishedProfessor v-else-if="!summary" :professor="professor" />
  <div v-else>
    <ProfessorReport v-model:tab="tab" :professor="professor" :summary="summary" :review-to="(pair) => `/resenar/${idOf(pair)}`" @report="openReport(null)">
      <template #reviews="{ professorSubject }">
        <ProfessorReviews :professor-id="id" :professor-subject="professorSubject" :subjects="professorSubject ? [] : published" @report="openReport($event.publicId)" />
      </template>
    </ProfessorReport>
    <ReportDialog v-model:open="reporting" :about="review ? 'una reseña' : `la ficha de ${professor.fullName}`" :targets="targets" :status="status" :error="reportError" @submit="sendReport" />
  </div>
</template>
