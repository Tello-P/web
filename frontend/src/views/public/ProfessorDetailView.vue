<script setup lang="ts">
import { ref, onMounted, computed, useId } from 'vue'
import { useRouter } from 'vue-router'
import {
  getProfessor, listProfessorSubjects, getSubject,
  listUniversities, listDegreesByUniversity, listSubjectsByDegree,
  createProfessorSubject,
} from '../../api/professors'
import { listReviewsByProfessor, createReview, likeReview } from '../../api/reviews'
import { listReviewTags } from '../../api/reviewTags'
import { submitProfessorClaim } from '../../api/moderation'
import { submitReport } from '../../api/users'
import { formatAverage, formatReviewCount } from '../../utils/format'
import { useAuthStore } from '../../stores/auth'
import { errorMessage, errorStatus } from '../../utils/errors'
import type { Professor, ProfessorSubject, ReviewOutput, ReviewInputPayload, ReviewTag, University, Degree, Subject } from '../../types/api'

const uid = useId()

const props = defineProps<{ id: string }>()
const auth = useAuthStore()
const router = useRouter()

const professor = ref<Professor | null>(null)
const reviews = ref<ReviewOutput[]>([])
const subjectOptions = ref<{ professorSubjectIri: string; subjectName: string }[]>([])
const filterSubject = ref<string>('')

const filteredReviews = computed(() =>
  filterSubject.value
    ? reviews.value.filter(r => r.subjectName === filterSubject.value)
    : reviews.value
)

const reviewSubjects = computed(() => [...new Set(reviews.value.map(r => r.subjectName))].sort())

async function loadAll() {
  const [profData, reviewsData, professorSubjects] = await Promise.all([
    getProfessor(props.id),
    listReviewsByProfessor(props.id),
    listProfessorSubjects(props.id),
  ])
  professor.value = profData
  reviews.value = reviewsData

  // Una asignatura que no carga no debe dejar sin reseñar las demás.
  const subjects = await Promise.allSettled(professorSubjects.map((ps: ProfessorSubject) => getSubject(ps.subject)))
  subjectOptions.value = subjects.flatMap((s, i) => (s.status === 'fulfilled'
    ? [{ professorSubjectIri: professorSubjects[i]['@id'], subjectName: s.value.name }]
    : []))
  if (subjectOptions.value.length > 0) {
    selectedProfessorSubject.value = subjectOptions.value[0].professorSubjectIri
  }
}

const loadError = ref('')

async function load() {
  loadError.value = ''
  try {
    await loadAll()
  } catch (e) {
    loadError.value = errorStatus(e) === 404
      ? 'Este profesor no existe o su ficha no está disponible.'
      : 'No se pudo cargar la ficha. Inténtalo de nuevo.'
  }
}

onMounted(load)

const averageLabel = computed(() =>
  professor.value ? formatAverage(professor.value.globalRatingCache, professor.value.reviewCount) : null,
)

// ── Formulario ────────────────────────────────────────────────────────────────

const selectedProfessorSubject = ref('')
const formError = ref<string | null>(null)
const formNotice = ref('')
const submitting = ref(false)
const showOptionalSections = ref(false)

function emptyForm(): ReviewInputPayload {
  return {
    professorSubject: '',
    scoreGlobal: 5,
    scoreDifficulty: null,
    scoreWorkload: null,
    scoreExamDifficulty: null,
    attendanceMandatory: null,
    attendanceCountsForGrade: null,
    manyAssignments: null,
    assignmentsWeightMoreThanExam: null,
    allowsNotesInExam: null,
    participationBoostsGrade: null,
    explainsWell: null,
    accessible: null,
    examIsTest: null,
    givesSecondChances: null,
    followsFixedSyllabus: null,
    gradesQuickly: null,
    repeatsOldExams: null,
    wrongAnswerPenalty: null,
    wrongAnswerPenaltyAmount: null,
    reusesOldQuestions: null,
    givesClosedSyllabus: null,
    unexpectedExams: null,
    sharesSampleExams: null,
    allowsCalculatorFormulaSheet: null,
    roundsUpFinalGrade: null,
    hasPartialExams: null,
    savesPartialGrades: null,
    assignmentsBoostGradeALot: null,
    hasFinalExam: null,
    canPassWithoutAttending: null,
    extraPoints: null,
    averagesEvenIfFail: null,
    reputationHard: null,
    takesAttendance: null,
    attendanceFrequency: null,
    penalizesSpelling: null,
    allowsLateSubmissions: null,
    requiresTutoringSessions: null,
    hasRecordedClassesOrOnlineMaterial: null,
    tags: [],
  }
}

const form = ref<ReviewInputPayload>(emptyForm())

const MAX_TAGS = 5
const availableTags = ref<ReviewTag[]>([])

// Las etiquetas son opcionales: si no cargan, el formulario sigue sirviendo.
async function loadTags() {
  try {
    availableTags.value = (await listReviewTags()).filter(t => t.active)
  } catch {
    availableTags.value = []
  }
  form.value.tags = form.value.tags.filter(iri => availableTags.value.some(t => t['@id'] === iri))
}

onMounted(loadTags)

async function submitReview() {
  formError.value = null
  formNotice.value = ''
  submitting.value = true
  try {
    await createReview({ ...form.value, professorSubject: selectedProfessorSubject.value })
    form.value = emptyForm()
    showOptionalSections.value = false
    // La reseña ya está guardada: un fallo al recargar no es un fallo de envío.
    await loadAll().catch(() => {
      formNotice.value = 'Tu reseña se ha guardado, pero la ficha no se ha podido actualizar. Recarga la página para verla.'
    })
  } catch (e: unknown) {
    const status = errorStatus(e)
    if (status === 409) {
      const detail = errorMessage(e, '')
      formError.value = detail
        ? `${detail} (el plazo se cuenta desde tu última edición de esta reseña)`
        : 'Ya reseñaste esto recientemente.'
    } else {
      formError.value = errorMessage(e, status === 429
        ? 'Demasiadas reseñas en poco tiempo. Espera un momento.'
        : 'No se pudo enviar la reseña.')
    }
    // Puede deberse a una etiqueta retirada con el formulario ya abierto.
    if (status === 422) await loadTags()
  } finally {
    submitting.value = false
  }
}

async function toggleLike(reviewId: string) {
  const review = reviews.value.find(r => r.id === reviewId)
  if (!review) return
  const wasLiked = review.likedByMe
  review.likedByMe = !wasLiked
  review.likeCount += wasLiked ? -1 : 1
  try {
    const { liked } = await likeReview(reviewId)
    if (liked !== review.likedByMe) {
      review.likeCount += liked ? 1 : -1
      review.likedByMe = liked
    }
  } catch {
    review.likedByMe = wasLiked
    review.likeCount += wasLiked ? 1 : -1
  }
}

// ── Reporte ───────────────────────────────────────────────────────────────────

// type: 'professor' envía como professor IRI; 'review' envía como review IRI (para reportar username via su reseña)
const reportTarget = ref<{ type: 'professor' | 'user' | 'subject' | 'degree'; label: string; iri: string } | null>(null)
const reportReason = ref('nombre_inapropiado')
const reportNote = ref('')
const reportSending = ref(false)
const reportSuccess = ref(false)
const reportError = ref<string | null>(null)

function openReport(type: 'professor' | 'user' | 'subject' | 'degree', label: string, iri: string) {
  reportTarget.value = { type, label, iri }
  reportReason.value = 'nombre_inapropiado'
  reportNote.value = ''
  reportSuccess.value = false
  reportError.value = null
}

async function sendReport() {
  if (!reportTarget.value) return
  reportSending.value = true
  reportError.value = null
  try {
    const payload: Record<string, unknown> = {
      reason: reportReason.value,
      reasonOtherText: reportReason.value === 'otro' ? reportNote.value.trim() || null : null,
    }
    const { type, iri } = reportTarget.value
    if (type === 'professor') payload.professor = iri
    else if (type === 'user') payload.targetUser = iri
    else if (type === 'subject') payload.subject = iri
    else if (type === 'degree') payload.degree = iri
    await submitReport(payload as Parameters<typeof submitReport>[0])
    reportSuccess.value = true
  } catch (e: unknown) {
    const status = (e as { response?: { status?: number } })?.response?.status
    const detail = (e as { response?: { data?: { detail?: string; 'hydra:description'?: string } } })?.response?.data
    if (status === 409) reportError.value = 'Ya tienes una denuncia pendiente sobre este contenido.'
    else if (status === 429) reportError.value = 'Demasiadas denuncias en poco tiempo. Espera un momento.'
    else reportError.value = detail?.detail ?? detail?.['hydra:description'] ?? 'No se pudo enviar el reporte.'
  } finally {
    reportSending.value = false
  }
}

// ── Añadir asignatura a este profesor ────────────────────────────────────────

const showAddSubject = ref(false)
const addSubjUnis = ref<University[]>([])
const addSubjDegrees = ref<Degree[]>([])
const addSubjSubjects = ref<Subject[]>([])
const addSubjForm = ref({ uniId: '', degreeId: '', subjectId: '' })
const addSubjSaving = ref(false)
const addSubjError = ref('')
const addSubjSuccess = ref('')

async function openAddSubject() {
  showAddSubject.value = true
  if (!addSubjUnis.value.length) addSubjUnis.value = await listUniversities()
}

async function onAddSubjUni(id: string) {
  addSubjDegrees.value = id ? await listDegreesByUniversity(id) : []
  addSubjForm.value.degreeId = ''
  addSubjForm.value.subjectId = ''
  addSubjSubjects.value = []
}

async function onAddSubjDegree(id: string) {
  addSubjSubjects.value = id ? await listSubjectsByDegree(id) : []
  addSubjForm.value.subjectId = ''
}

async function submitAddSubject() {
  addSubjError.value = ''
  addSubjSuccess.value = ''
  const subject = addSubjSubjects.value.find(s => s.id === addSubjForm.value.subjectId)
  if (!subject || !professor.value) return
  addSubjSaving.value = true
  try {
    const created = await createProfessorSubject({ professor: professor.value['@id'], subject: subject['@id'] })
    subjectOptions.value = [...subjectOptions.value, { professorSubjectIri: created['@id'], subjectName: subject.name }]
    // Era la primera: el formulario acaba de aparecer y no tenía nada elegido.
    selectedProfessorSubject.value ||= created['@id']
    addSubjSuccess.value = `"${subject.name}" añadida correctamente.`
    addSubjForm.value = { uniId: '', degreeId: '', subjectId: '' }
    addSubjDegrees.value = []
    addSubjSubjects.value = []
  } catch {
    addSubjError.value = 'No se pudo añadir la asignatura. Puede que ya exista.'
  } finally {
    addSubjSaving.value = false
  }
}

// ── Reclamación de perfil ─────────────────────────────────────────────────────

const showClaimForm = ref(false)
const claimForm = ref({ requesterName: '', requesterEmail: '', message: '', type: 'supresion' as 'supresion' | 'oposicion' | 'rectificacion' })
const claimSubmitting = ref(false)
const claimError = ref<string | null>(null)
const claimSuccess = ref(false)

async function submitClaim() {
  claimError.value = null
  claimSubmitting.value = true
  try {
    await submitProfessorClaim({
      ...claimForm.value,
      professor: `/api/professors/${props.id}`,
      honeypot: '',
    })
    claimSuccess.value = true
    showClaimForm.value = false
  } catch {
    claimError.value = 'No se pudo enviar la solicitud. Inténtalo de nuevo.'
  } finally {
    claimSubmitting.value = false
  }
}

// ── Helpers de visualización ──────────────────────────────────────────────────

function globalScoreColor(v: number): string {
  if (v >= 7) return 'text-green-600'
  if (v >= 5) return 'text-yellow-600'
  return 'text-red-500'
}

// Campos booleanos por sección para mostrar en las reseñas (solo los que no son null)
type BoolSection = { label: string; key: keyof ReviewOutput }

const generalFields: BoolSection[] = [
  { label: 'Asistencia obligatoria', key: 'attendanceMandatory' },
  { label: 'Asistencia cuenta para nota', key: 'attendanceCountsForGrade' },
  { label: 'Muchos trabajos', key: 'manyAssignments' },
  { label: 'Trabajos pesan más que el examen', key: 'assignmentsWeightMoreThanExam' },
  { label: 'Permite apuntes en el examen', key: 'allowsNotesInExam' },
  { label: 'Sube nota con participación', key: 'participationBoostsGrade' },
  { label: 'Explica bien', key: 'explainsWell' },
  { label: 'Resuelve dudas / accesible', key: 'accessible' },
  { label: 'Examen tipo test', key: 'examIsTest' },
  { label: 'Da segundas oportunidades', key: 'givesSecondChances' },
  { label: 'Sigue temario fijo', key: 'followsFixedSyllabus' },
  { label: 'Corrige rápido', key: 'gradesQuickly' },
]

const examFields: BoolSection[] = [
  { label: 'Repite exámenes de años anteriores', key: 'repeatsOldExams' },
  { label: 'Reutiliza preguntas de exámenes pasados', key: 'reusesOldQuestions' },
  { label: 'Da temario cerrado', key: 'givesClosedSyllabus' },
  { label: 'Exámenes sorpresa', key: 'unexpectedExams' },
  { label: 'Sube modelos de examen', key: 'sharesSampleExams' },
  { label: 'Permite calculadora / formulario', key: 'allowsCalculatorFormulaSheet' },
  { label: 'Redondea la nota hacia arriba', key: 'roundsUpFinalGrade' },
]

const tricksFields: BoolSection[] = [
  { label: 'Tiene liberatorios (parciales)', key: 'hasPartialExams' },
  { label: 'Guarda notas de parciales', key: 'savesPartialGrades' },
  { label: 'Los trabajos suben mucho la nota', key: 'assignmentsBoostGradeALot' },
  { label: 'Hay examen final', key: 'hasFinalExam' },
  { label: 'Se puede aprobar sin asistir', key: 'canPassWithoutAttending' },
  { label: 'Da puntos extra', key: 'extraPoints' },
  { label: 'Hace media aunque suspendas una parte', key: 'averagesEvenIfFail' },
]

const logisticsFields: BoolSection[] = [
  { label: 'Penaliza faltas de ortografía', key: 'penalizesSpelling' },
  { label: 'Permite entregar tarde', key: 'allowsLateSubmissions' },
  { label: 'Exige tutorías', key: 'requiresTutoringSessions' },
  { label: 'Clases grabadas / material online', key: 'hasRecordedClassesOrOnlineMaterial' },
]

function answeredBoolFields(review: ReviewOutput, fields: BoolSection[]) {
  return fields.filter(f => review[f.key] != null)
}
</script>

<template>
  <div v-if="professor" class="space-y-8">

    <!-- Header del profesor -->
    <div class="rounded-xl border border-gray-200 bg-white shadow-sm p-6 space-y-3">
      <button
        class="flex items-center gap-1 text-sm text-gray-500 hover:text-gray-700 transition"
        @click="router.back()"
      >
        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
          <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" />
        </svg>
        Volver
      </button>

      <div class="flex items-center gap-3">
        <h1 class="text-2xl font-bold text-gray-800">{{ professor.fullName }}</h1>
        <button
          v-if="auth.isAuthenticated"
          class="rounded-full border border-gray-200 px-2 py-0.5 text-xs text-gray-400 hover:border-red-300 hover:text-red-500 transition"
          @click="openReport('professor', professor.fullName, professor['@id'])"
        >Reportar</button>
      </div>

      <p v-if="averageLabel === null" class="text-sm text-gray-500">Aún sin valoraciones</p>
      <div v-else class="flex items-center gap-3">
        <div class="flex items-center gap-1.5">
          <svg class="h-5 w-5 text-yellow-400" fill="currentColor" viewBox="0 0 20 20">
            <path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z" />
          </svg>
          <span :class="['text-2xl font-bold', globalScoreColor(professor.globalRatingCache)]">{{ averageLabel }}</span>
          <span class="text-sm text-gray-400">/ 10</span>
        </div>
        <span class="text-sm text-gray-400">({{ formatReviewCount(professor.reviewCount) }})</span>
      </div>
    </div>

    <!-- Reclamación de perfil -->
    <div v-if="claimSuccess" class="rounded-xl border border-green-200 bg-green-50 p-4 text-sm text-green-700">
      Solicitud enviada correctamente. El equipo de administración la revisará y se pondrá en contacto contigo.
    </div>

    <div v-else class="rounded-xl border border-gray-200 bg-white shadow-sm p-4">
      <div v-if="!showClaimForm" class="flex items-center justify-between">
        <p class="text-sm text-gray-500">¿Eres este profesor y quieres gestionar tu perfil o reseñas?</p>
        <button
          class="shrink-0 ml-4 rounded-lg border border-purple-700 px-3 py-1.5 text-sm text-purple-700 hover:bg-purple-50 transition"
          @click="showClaimForm = true"
        >
          Soy este profesor
        </button>
      </div>

      <form v-else class="space-y-4" @submit.prevent="submitClaim">
        <div class="flex items-center justify-between">
          <h3 class="text-sm font-semibold text-gray-700">Solicitud sobre tu perfil</h3>
          <button type="button" class="text-xs text-gray-400 hover:text-gray-600" @click="showClaimForm = false">Cancelar</button>
        </div>

        <div class="space-y-1">
          <p :id="`${uid}-claimType`" class="block text-xs font-medium text-gray-600">¿Qué solicitas?</p>
          <div role="radiogroup" :aria-labelledby="`${uid}-claimType`" class="flex gap-2 flex-wrap">
            <label v-for="opt in [
              { value: 'supresion', label: 'Eliminación de mis datos / reseñas' },
              { value: 'oposicion', label: 'Oposición al tratamiento' },
              { value: 'rectificacion', label: 'Corrección de datos incorrectos' },
            ]" :key="opt.value" class="flex items-center gap-1.5 text-xs cursor-pointer">
              <input type="radio" :value="opt.value" v-model="claimForm.type" class="accent-purple-700" />
              {{ opt.label }}
            </label>
          </div>
        </div>

        <div class="grid gap-3 sm:grid-cols-2">
          <div class="space-y-1">
            <label :for="`${uid}-claimForm-requesterName`" class="block text-xs font-medium text-gray-600">Tu nombre completo <span class="text-red-500">*</span></label>
            <input :id="`${uid}-claimForm-requesterName`"
              v-model="claimForm.requesterName"
              required
              placeholder="Nombre Apellido"
              class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-purple-500"
            />
          </div>
          <div class="space-y-1">
            <label :for="`${uid}-claimForm-requesterEmail`" class="block text-xs font-medium text-gray-600">Email institucional <span class="text-red-500">*</span></label>
            <input :id="`${uid}-claimForm-requesterEmail`"
              v-model="claimForm.requesterEmail"
              type="email"
              required
              placeholder="nombre@universidad.es"
              class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-purple-500"
            />
          </div>
        </div>

        <div class="space-y-1">
          <label :for="`${uid}-claimForm-message`" class="block text-xs font-medium text-gray-600">Explica brevemente tu solicitud</label>
          <textarea :id="`${uid}-claimForm-message`"
            v-model="claimForm.message"
            rows="3"
            placeholder="Describe el motivo de tu solicitud o qué información consideras incorrecta…"
            class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-purple-500 resize-none"
          ></textarea>
        </div>

        <p class="text-xs text-gray-400">
          Verificaremos tu identidad por email antes de tomar ninguna acción. Plazo de respuesta: 1 mes (Art. 12 RGPD).
        </p>

        <p v-if="claimError" class="rounded-lg bg-red-50 px-3 py-2 text-xs text-red-600">{{ claimError }}</p>

        <button
          type="submit"
          :disabled="claimSubmitting"
          class="rounded-lg bg-purple-700 px-4 py-2 text-sm text-white font-medium hover:bg-purple-800 transition disabled:opacity-50"
        >
          {{ claimSubmitting ? 'Enviando…' : 'Enviar solicitud' }}
        </button>
      </form>
    </div>

    <!-- Lista de reseñas -->
    <section>
      <div class="mb-3 flex items-center justify-between gap-3 flex-wrap">
        <h2 class="text-lg font-semibold text-gray-700">
          Reseñas
          <span v-if="filterSubject" class="text-sm font-normal text-gray-400">({{ filteredReviews.length }} de {{ reviews.length }})</span>
        </h2>
        <div v-if="reviewSubjects.length > 1" class="flex items-center gap-2">
          <label :for="`${uid}-filterSubject`" class="text-xs text-gray-500 shrink-0">Filtrar por asignatura:</label>
          <select :id="`${uid}-filterSubject`"
            v-model="filterSubject"
            class="rounded-lg border border-gray-300 px-2 py-1.5 text-xs focus:outline-none focus:ring-2 focus:ring-purple-500"
          >
            <option value="">Todas</option>
            <option v-for="s in reviewSubjects" :key="s" :value="s">{{ s }}</option>
          </select>
        </div>
      </div>
      <div class="space-y-4">

        <div
          v-for="r in filteredReviews"
          :key="r.id"
          class="rounded-xl border border-gray-200 bg-white shadow-sm p-5 space-y-4"
        >
          <!-- Cabecera -->
          <div class="flex items-center justify-between">
            <div class="flex items-center gap-2">
              <div class="h-8 w-8 rounded-full bg-purple-100 flex items-center justify-center text-purple-700 text-sm font-bold">
                {{ r.username.charAt(0).toUpperCase() }}
              </div>
              <div>
                <div class="flex items-center gap-1.5">
                  <span class="text-sm font-medium text-gray-700">{{ r.username }}</span>
                  <button
                    v-if="auth.isAuthenticated"
                    class="rounded-full border border-gray-100 px-1.5 py-0.5 text-xs text-gray-300 hover:border-red-300 hover:text-red-400 transition"
                    @click.stop="openReport('user', r.username, '/api/users/' + r.userId)"
                  >!</button>
                </div>
                <div class="flex items-center gap-1.5">
                  <p class="text-xs text-purple-600 font-medium">{{ r.subjectName }}</p>
                  <button
                    v-if="auth.isAuthenticated"
                    class="rounded-full border border-gray-100 px-1 py-0.5 text-xs text-gray-300 hover:border-red-300 hover:text-red-400 transition leading-none"
                    @click.stop="openReport('subject', r.subjectName, r.subjectIri)"
                    title="Reportar asignatura"
                  >!</button>
                </div>
                <div class="flex items-center gap-1.5">
                  <p class="text-xs text-gray-400">{{ r.degreeName }}</p>
                  <button
                    v-if="auth.isAuthenticated"
                    class="rounded-full border border-gray-100 px-1 py-0.5 text-xs text-gray-300 hover:border-red-300 hover:text-red-400 transition leading-none"
                    @click.stop="openReport('degree', r.degreeName, r.degreeIri)"
                    title="Reportar grado"
                  >!</button>
                </div>
              </div>
            </div>
            <span class="text-xs text-gray-400">{{ r.date }}</span>
          </div>

          <!-- Puntuación global -->
          <div class="flex items-center gap-4">
            <div class="flex flex-col items-center">
              <span :class="['text-3xl font-bold', globalScoreColor(r.scoreGlobal)]">{{ r.scoreGlobal }}</span>
              <span class="text-xs text-gray-400">/ 10</span>
            </div>
            <div class="flex-1 space-y-1.5">
              <div v-if="r.scoreDifficulty != null" class="flex items-center gap-2">
                <span class="text-xs text-gray-500 w-20 shrink-0 sm:w-28">Dificultad de aprobar</span>
                <div class="flex min-w-0 flex-1 gap-0.5 sm:flex-none">
                  <span
                    v-for="i in 10" :key="i"
                    :class="['h-2 flex-1 rounded-sm sm:w-3 sm:flex-none', i <= r.scoreDifficulty! ? 'bg-orange-400' : 'bg-gray-200']"
                  ></span>
                </div>
                <span class="text-xs text-gray-500">{{ r.scoreDifficulty }}/10</span>
              </div>
              <div v-if="r.scoreWorkload != null" class="flex items-center gap-2">
                <span class="text-xs text-gray-500 w-20 shrink-0 sm:w-28">Carga de trabajo</span>
                <div class="flex min-w-0 flex-1 gap-0.5 sm:flex-none">
                  <span
                    v-for="i in 10" :key="i"
                    :class="['h-2 flex-1 rounded-sm sm:w-3 sm:flex-none', i <= r.scoreWorkload! ? 'bg-blue-400' : 'bg-gray-200']"
                  ></span>
                </div>
                <span class="text-xs text-gray-500">{{ r.scoreWorkload }}/10</span>
              </div>
              <div v-if="r.scoreExamDifficulty != null" class="flex items-center gap-2">
                <span class="text-xs text-gray-500 w-20 shrink-0 sm:w-28">Exámenes</span>
                <div class="flex min-w-0 flex-1 gap-0.5 sm:flex-none">
                  <span
                    v-for="i in 10" :key="i"
                    :class="['h-2 flex-1 rounded-sm sm:w-3 sm:flex-none', i <= r.scoreExamDifficulty! ? 'bg-red-400' : 'bg-gray-200']"
                  ></span>
                </div>
                <span class="text-xs text-gray-500">{{ r.scoreExamDifficulty }}/10</span>
              </div>
            </div>
          </div>

          <!-- Reputación (campo especial) -->
          <div v-if="r.reputationHard != null">
            <span
              :class="['inline-flex items-center gap-1 rounded-full px-3 py-1 text-xs font-medium',
                r.reputationHard ? 'bg-red-100 text-red-700' : 'bg-green-100 text-green-700']"
            >
              {{ r.reputationHard ? '💀 Fama de hueso' : '😊 Fama de fácil' }}
            </span>
          </div>

          <!-- Etiquetas -->
          <ul v-if="r.tags.length > 0" class="flex flex-wrap gap-1.5" aria-label="Etiquetas">
            <li
              v-for="t in r.tags"
              :key="t.id"
              class="rounded-full bg-purple-100 px-2.5 py-0.5 text-xs font-medium text-purple-700"
            >{{ t.name }}</li>
          </ul>

          <!-- General -->
          <div v-if="answeredBoolFields(r, generalFields).length > 0">
            <p class="text-xs font-semibold uppercase tracking-wide text-gray-400 mb-1.5">General</p>
            <div class="flex flex-wrap gap-1.5">
              <span
                v-for="f in answeredBoolFields(r, generalFields)"
                :key="f.key"
                :class="['inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-xs',
                  r[f.key] ? 'border-green-200 bg-green-50 text-green-700' : 'border-red-200 bg-red-50 text-red-600']"
              >
                <span>{{ r[f.key] ? '✓' : '✗' }}</span>
                {{ f.label }}
              </span>
            </div>
          </div>

          <!-- Exámenes -->
          <div v-if="answeredBoolFields(r, examFields).length > 0 || r.wrongAnswerPenalty != null">
            <p class="text-xs font-semibold uppercase tracking-wide text-gray-400 mb-1.5">Exámenes</p>
            <div class="flex flex-wrap gap-1.5">
              <span
                v-for="f in answeredBoolFields(r, examFields)"
                :key="f.key"
                :class="['inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-xs',
                  r[f.key] ? 'border-green-200 bg-green-50 text-green-700' : 'border-red-200 bg-red-50 text-red-600']"
              >
                <span>{{ r[f.key] ? '✓' : '✗' }}</span>
                {{ f.label }}
              </span>
              <span
                v-if="r.wrongAnswerPenalty != null"
                :class="['inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-xs',
                  r.wrongAnswerPenalty ? 'border-red-200 bg-red-50 text-red-600' : 'border-green-200 bg-green-50 text-green-700']"
              >
                <span>{{ r.wrongAnswerPenalty ? '✗' : '✓' }}</span>
                Los fallos restan<template v-if="r.wrongAnswerPenalty && r.wrongAnswerPenaltyAmount"> ({{ r.wrongAnswerPenaltyAmount }})</template>
              </span>
            </div>
          </div>

          <!-- Trucos para aprobar -->
          <div v-if="answeredBoolFields(r, tricksFields).length > 0">
            <p class="text-xs font-semibold uppercase tracking-wide text-gray-400 mb-1.5">Trucos para aprobar</p>
            <div class="flex flex-wrap gap-1.5">
              <span
                v-for="f in answeredBoolFields(r, tricksFields)"
                :key="f.key"
                :class="['inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-xs',
                  r[f.key] ? 'border-green-200 bg-green-50 text-green-700' : 'border-red-200 bg-red-50 text-red-600']"
              >
                <span>{{ r[f.key] ? '✓' : '✗' }}</span>
                {{ f.label }}
              </span>
            </div>
          </div>

          <!-- Logística -->
          <div v-if="answeredBoolFields(r, logisticsFields).length > 0 || r.takesAttendance != null">
            <p class="text-xs font-semibold uppercase tracking-wide text-gray-400 mb-1.5">Logística</p>
            <div class="flex flex-wrap gap-1.5">
              <span
                v-if="r.takesAttendance != null"
                :class="['inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-xs',
                  r.takesAttendance ? 'border-orange-200 bg-orange-50 text-orange-700' : 'border-green-200 bg-green-50 text-green-700']"
              >
                <span>{{ r.takesAttendance ? '✓' : '✗' }}</span>
                Pasa lista<template v-if="r.takesAttendance && r.attendanceFrequency"> ({{ r.attendanceFrequency }})</template>
              </span>
              <span
                v-for="f in answeredBoolFields(r, logisticsFields)"
                :key="f.key"
                :class="['inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-xs',
                  r[f.key] ? 'border-green-200 bg-green-50 text-green-700' : 'border-red-200 bg-red-50 text-red-600']"
              >
                <span>{{ r[f.key] ? '✓' : '✗' }}</span>
                {{ f.label }}
              </span>
            </div>
          </div>

          <!-- Like -->
          <div class="flex items-center justify-between pt-1 border-t border-gray-100">
            <button
              v-if="auth.isAuthenticated"
              :class="['flex items-center gap-1.5 text-sm transition', r.likedByMe ? 'text-purple-700 font-medium' : 'text-gray-500 hover:text-purple-700']"
              @click="toggleLike(r.id)"
            >
              <svg class="h-4 w-4" :fill="r.likedByMe ? 'currentColor' : 'none'" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round"
                  d="M14 10h4.764a2 2 0 011.789 2.894l-3.5 7A2 2 0 0115.263 21h-4.017c-.163 0-.326-.02-.485-.06L7 20m7-10V5a2 2 0 00-2-2h-.095c-.5 0-.905.405-.905.905 0 .714-.211 1.412-.608 1.91L7 9m7 1H7m0 0H4a1 1 0 00-1 1v6a1 1 0 001 1h2.5" />
              </svg>
              Útil <span v-if="r.likeCount > 0" class="text-xs">({{ r.likeCount }})</span>
            </button>
            <span v-else-if="r.likeCount > 0" class="text-xs text-gray-400">{{ r.likeCount }} útil{{ r.likeCount === 1 ? '' : 'es' }}</span>
          </div>
        </div>

        <p v-if="filteredReviews.length === 0" class="text-center text-gray-400 py-8">
          {{ reviews.length === 0 ? 'Aún no hay reseñas para este profesor.' : 'No hay reseñas para esta asignatura.' }}
        </p>
      </div>
    </section>

    <!-- Añadir asignatura -->
    <section v-if="auth.isAuthenticated">
      <div v-if="!showAddSubject">
        <button
          type="button"
          class="flex items-center gap-2 rounded-lg border border-dashed border-purple-300 px-4 py-2.5 text-sm text-purple-700 hover:bg-purple-50 transition"
          @click="openAddSubject"
        >
          <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
          </svg>
          Añadir asignatura a este profesor
        </button>
      </div>

      <div v-else class="rounded-xl border border-gray-200 bg-white shadow-sm p-5 space-y-4">
        <div class="flex items-center justify-between">
          <h3 class="text-sm font-semibold text-gray-700">Añadir asignatura a {{ professor?.fullName }}</h3>
          <button type="button" class="text-gray-400 hover:text-gray-600 text-lg leading-none" @click="showAddSubject = false">✕</button>
        </div>

        <div class="grid gap-3 sm:grid-cols-3">
          <div class="space-y-1">
            <label :for="`${uid}-addSubjForm-uniId`" class="block text-xs font-medium text-gray-600">Universidad</label>
            <select :id="`${uid}-addSubjForm-uniId`"
              v-model="addSubjForm.uniId"
              class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-purple-500"
              @change="onAddSubjUni(addSubjForm.uniId)"
            >
              <option value="">Selecciona…</option>
              <option v-for="u in addSubjUnis" :key="u.id" :value="u.id">{{ u.acronym }}</option>
            </select>
          </div>
          <div class="space-y-1">
            <label :for="`${uid}-addSubjForm-degreeId`" class="block text-xs font-medium text-gray-600">Grado</label>
            <select :id="`${uid}-addSubjForm-degreeId`"
              v-model="addSubjForm.degreeId"
              :disabled="!addSubjForm.uniId"
              class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-purple-500 disabled:bg-gray-100 disabled:text-gray-400"
              @change="onAddSubjDegree(addSubjForm.degreeId)"
            >
              <option value="">Selecciona…</option>
              <option v-for="d in addSubjDegrees" :key="d.id" :value="d.id">{{ d.name }}</option>
            </select>
          </div>
          <div class="space-y-1">
            <label :for="`${uid}-addSubjForm-subjectId`" class="block text-xs font-medium text-gray-600">Asignatura</label>
            <select :id="`${uid}-addSubjForm-subjectId`"
              v-model="addSubjForm.subjectId"
              :disabled="!addSubjForm.degreeId"
              class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-purple-500 disabled:bg-gray-100 disabled:text-gray-400"
            >
              <option value="">Selecciona…</option>
              <option v-for="s in addSubjSubjects" :key="s.id" :value="s.id">{{ s.name }}</option>
            </select>
          </div>
        </div>

        <p v-if="addSubjError" class="text-xs text-red-600">{{ addSubjError }}</p>
        <p v-if="addSubjSuccess" class="text-xs text-green-700">{{ addSubjSuccess }}</p>

        <button
          type="button"
          :disabled="addSubjSaving || !addSubjForm.subjectId"
          class="rounded-lg bg-purple-700 px-4 py-2 text-sm text-white font-medium hover:bg-purple-800 transition disabled:opacity-50"
          @click="submitAddSubject"
        >
          {{ addSubjSaving ? 'Guardando…' : 'Añadir asignatura' }}
        </button>
      </div>
    </section>

    <!-- Formulario de reseña -->
    <section v-if="auth.isAuthenticated && subjectOptions.length > 0">
      <h2 class="mb-3 text-lg font-semibold text-gray-700">Escribir reseña</h2>
      <form class="rounded-xl border border-gray-200 bg-white shadow-sm p-6 space-y-6" @submit.prevent="submitReview">

        <!-- Asignatura -->
        <div class="space-y-1">
          <label :for="`${uid}-selectedProfessorSubject`" class="block text-sm font-medium text-gray-700">Asignatura</label>
          <select :id="`${uid}-selectedProfessorSubject`"
            v-model="selectedProfessorSubject"
            class="w-full rounded-lg border border-gray-300 px-3 py-2 focus:outline-none focus:ring-2 focus:ring-purple-500"
          >
            <option v-for="o in subjectOptions" :key="o.professorSubjectIri" :value="o.professorSubjectIri">
              {{ o.subjectName }}
            </option>
          </select>
        </div>

        <!-- Valoración global -->
        <div class="space-y-2">
          <label :for="`${uid}-form-scoreGlobal`" class="block text-sm font-medium text-gray-700">
            Valoración global <span class="text-red-500">*</span>
          </label>
          <div class="flex items-center gap-4">
            <input :id="`${uid}-form-scoreGlobal`"
              v-model.number="form.scoreGlobal"
              type="range" min="1" max="10" step="1"
              class="flex-1 accent-purple-700"
            />
            <span :class="['text-2xl font-bold w-12 text-right', globalScoreColor(form.scoreGlobal)]">
              {{ form.scoreGlobal }}
            </span>
          </div>
          <div class="flex justify-between text-xs text-gray-400 px-0.5">
            <span>Muy malo</span><span>Regular</span><span>Excelente</span>
          </div>
        </div>

        <!-- Selectores 1-5 obligatorios -->
        <div class="space-y-3">
          <div class="grid gap-3 sm:grid-cols-3">
            <div v-for="(cfg, idx) in [
              { label: 'Dificultad de aprobar', key: 'scoreDifficulty', color: 'bg-orange-400', required: true },
              { label: 'Carga de trabajo', key: 'scoreWorkload', color: 'bg-blue-400', required: true },
              { label: 'Dificultad exámenes', key: 'scoreExamDifficulty', color: 'bg-red-400', required: true },
            ]" :key="idx" class="space-y-1.5">
              <p class="text-xs font-medium text-gray-700">
                {{ cfg.label }} <span class="text-red-500">*</span>
              </p>
              <div class="flex gap-1 flex-wrap">
                <button
                  v-for="n in 10" :key="n"
                  type="button"
                  :class="['h-7 w-7 rounded text-xs font-medium transition',
                    (form as any)[cfg.key] === n
                      ? `${cfg.color} text-white`
                      : 'bg-gray-100 text-gray-500 hover:bg-gray-200']"
                  @click="(form as any)[cfg.key] = n"
                >{{ n }}</button>
              </div>
              <p v-if="(form as any)[cfg.key] === null && formError" class="text-xs text-red-500">Obligatorio</p>
            </div>
          </div>
        </div>

        <!-- Etiquetas -->
        <fieldset v-if="availableTags.length > 0" class="space-y-2" aria-describedby="tags-help">
          <legend class="text-sm font-medium text-gray-700">
            Etiquetas <span class="text-xs font-normal text-gray-500">(opcional)</span>
          </legend>
          <p id="tags-help" class="text-xs text-gray-500" aria-live="polite">
            Elige hasta {{ MAX_TAGS }}. Seleccionadas: {{ form.tags.length }} de {{ MAX_TAGS }}.
          </p>
          <div class="flex flex-wrap gap-2">
            <label
              v-for="t in availableTags"
              :key="t.id"
              class="relative cursor-pointer rounded-full border border-gray-300 bg-white px-3 py-1.5 text-xs text-gray-700 transition hover:border-purple-400 has-checked:border-purple-700 has-checked:bg-purple-700 has-checked:font-medium has-checked:text-white has-disabled:cursor-not-allowed has-disabled:opacity-50 has-focus-visible:ring-2 has-focus-visible:ring-purple-500 has-focus-visible:ring-offset-2"
            >
              <input
                v-model="form.tags"
                type="checkbox"
                class="sr-only"
                :value="t['@id']"
                :disabled="form.tags.length >= MAX_TAGS && !form.tags.includes(t['@id'])"
              />
              {{ t.name }}
            </label>
          </div>
        </fieldset>

        <!-- Secciones opcionales (ocultas por defecto) -->
        <div class="border-t border-gray-100 pt-3">
          <button
            type="button"
            class="flex items-center gap-2 text-sm text-purple-700 hover:text-purple-900 transition"
            @click="showOptionalSections = !showOptionalSections"
          >
            <svg :class="['h-4 w-4 transition-transform', showOptionalSections ? 'rotate-90' : '']" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
              <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
            </svg>
            {{ showOptionalSections ? 'Ocultar detalles opcionales' : 'Añadir más detalles (opcional)' }}
          </button>
        </div>

        <template v-if="showOptionalSections">

        <!-- Sección General -->
        <fieldset class="space-y-2">
          <legend class="text-sm font-semibold text-gray-700">General</legend>
          <div class="grid gap-2 sm:grid-cols-2">
            <div v-for="f in [
              { label: '¿Hay que asistir obligatoriamente?', key: 'attendanceMandatory' },
              { label: '¿Asistencia cuenta para la nota?', key: 'attendanceCountsForGrade' },
              { label: '¿Manda muchos trabajos?', key: 'manyAssignments' },
              { label: '¿Los trabajos pesan más que el examen?', key: 'assignmentsWeightMoreThanExam' },
              { label: '¿Permite apuntes en el examen?', key: 'allowsNotesInExam' },
              { label: '¿Sube nota con participación?', key: 'participationBoostsGrade' },
              { label: '¿Explica bien / claro?', key: 'explainsWell' },
              { label: '¿Resuelve dudas / accesible?', key: 'accessible' },
              { label: '¿Examen tipo test?', key: 'examIsTest' },
              { label: '¿Da segundas oportunidades?', key: 'givesSecondChances' },
              { label: '¿Sigue un temario fijo?', key: 'followsFixedSyllabus' },
              { label: '¿Corrige rápido?', key: 'gradesQuickly' },
            ]" :key="f.key" class="flex items-center justify-between rounded-lg border border-gray-100 bg-gray-50 px-3 py-2">
              <span class="text-xs text-gray-600">{{ f.label }}</span>
              <div class="flex rounded-lg overflow-hidden border border-gray-200 text-xs shrink-0 ml-2">
                <button
                  type="button"
                  :class="['px-2 py-1 transition', (form as any)[f.key] === true ? 'bg-green-500 text-white' : 'bg-white text-gray-500 hover:bg-gray-100']"
                  @click="(form as any)[f.key] = (form as any)[f.key] === true ? null : true"
                >Sí</button>
                <button
                  type="button"
                  :class="['px-2 py-1 transition border-l border-gray-200', (form as any)[f.key] === false ? 'bg-red-500 text-white' : 'bg-white text-gray-500 hover:bg-gray-100']"
                  @click="(form as any)[f.key] = (form as any)[f.key] === false ? null : false"
                >No</button>
              </div>
            </div>
          </div>
        </fieldset>

        <!-- Exámenes -->
        <fieldset class="space-y-2">
          <legend class="text-sm font-semibold text-gray-700">Exámenes <span class="text-xs font-normal text-gray-400">(opcional)</span></legend>
          <div class="grid gap-2 sm:grid-cols-2">
            <div v-for="f in [
              { label: '¿Repite exámenes de años anteriores?', key: 'repeatsOldExams' },
              { label: '¿Reutiliza preguntas de exámenes pasados?', key: 'reusesOldQuestions' },
              { label: '¿Da temario cerrado?', key: 'givesClosedSyllabus' },
              { label: '¿Exámenes sorpresa?', key: 'unexpectedExams' },
              { label: '¿Sube modelos de examen?', key: 'sharesSampleExams' },
              { label: '¿Permite calculadora / formulario?', key: 'allowsCalculatorFormulaSheet' },
              { label: '¿Redondea la nota final hacia arriba?', key: 'roundsUpFinalGrade' },
            ]" :key="f.key" class="flex items-center justify-between rounded-lg border border-gray-100 bg-gray-50 px-3 py-2">
              <span class="text-xs text-gray-600">{{ f.label }}</span>
              <div class="flex rounded-lg overflow-hidden border border-gray-200 text-xs shrink-0 ml-2">
                <button
                  type="button"
                  :class="['px-2 py-1 transition', (form as any)[f.key] === true ? 'bg-green-500 text-white' : 'bg-white text-gray-500 hover:bg-gray-100']"
                  @click="(form as any)[f.key] = (form as any)[f.key] === true ? null : true"
                >Sí</button>
                <button
                  type="button"
                  :class="['px-2 py-1 transition border-l border-gray-200', (form as any)[f.key] === false ? 'bg-red-500 text-white' : 'bg-white text-gray-500 hover:bg-gray-100']"
                  @click="(form as any)[f.key] = (form as any)[f.key] === false ? null : false"
                >No</button>
              </div>
            </div>

            <!-- Fallos restan (caso especial) -->
            <div class="rounded-lg border border-gray-100 bg-gray-50 px-3 py-2 space-y-2 sm:col-span-2">
              <div class="flex items-center justify-between">
                <span class="text-xs text-gray-600">¿Los fallos restan en el test?</span>
                <div class="flex rounded-lg overflow-hidden border border-gray-200 text-xs shrink-0 ml-2">
                  <button
                    type="button"
                    :class="['px-2 py-1 transition', form.wrongAnswerPenalty === true ? 'bg-red-500 text-white' : 'bg-white text-gray-500 hover:bg-gray-100']"
                    @click="form.wrongAnswerPenalty = form.wrongAnswerPenalty === true ? null : true"
                  >Sí</button>
                  <button
                    type="button"
                    :class="['px-2 py-1 transition border-l border-gray-200', form.wrongAnswerPenalty === false ? 'bg-green-500 text-white' : 'bg-white text-gray-500 hover:bg-gray-100']"
                    @click="form.wrongAnswerPenalty = form.wrongAnswerPenalty === false ? null : false"
                  >No</button>
                </div>
              </div>
              <div v-if="form.wrongAnswerPenalty === true" class="flex items-center gap-2">
                <span class="text-xs text-gray-500">¿Cuánto resta?</span>
                <div class="flex gap-1">
                  <button
                    v-for="amt in ['1/4', '1/3', '1/2']"
                    :key="amt"
                    type="button"
                    :class="['px-2 py-1 rounded text-xs border transition',
                      form.wrongAnswerPenaltyAmount === amt
                        ? 'bg-red-100 border-red-400 text-red-700 font-medium'
                        : 'border-gray-200 bg-white text-gray-500 hover:bg-gray-50']"
                    @click="form.wrongAnswerPenaltyAmount = form.wrongAnswerPenaltyAmount === amt ? null : amt"
                  >{{ amt }}</button>
                </div>
              </div>
            </div>
          </div>
        </fieldset>

        <!-- Trucos para aprobar -->
        <fieldset class="space-y-2">
          <legend class="text-sm font-semibold text-gray-700">Trucos para aprobar <span class="text-xs font-normal text-gray-400">(opcional)</span></legend>
          <div class="grid gap-2 sm:grid-cols-2">
            <div v-for="f in [
              { label: '¿Tiene liberatorios (parciales)?', key: 'hasPartialExams' },
              { label: '¿Guarda notas de parciales para la siguiente convocatoria?', key: 'savesPartialGrades' },
              { label: '¿Los trabajos suben mucho la nota?', key: 'assignmentsBoostGradeALot' },
              { label: '¿Hay examen final?', key: 'hasFinalExam' },
              { label: '¿Se puede aprobar sin asistir?', key: 'canPassWithoutAttending' },
              { label: '¿Da puntos extra?', key: 'extraPoints' },
              { label: '¿Hace media aunque suspendas una parte?', key: 'averagesEvenIfFail' },
            ]" :key="f.key" class="flex items-center justify-between rounded-lg border border-gray-100 bg-gray-50 px-3 py-2">
              <span class="text-xs text-gray-600">{{ f.label }}</span>
              <div class="flex rounded-lg overflow-hidden border border-gray-200 text-xs shrink-0 ml-2">
                <button
                  type="button"
                  :class="['px-2 py-1 transition', (form as any)[f.key] === true ? 'bg-green-500 text-white' : 'bg-white text-gray-500 hover:bg-gray-100']"
                  @click="(form as any)[f.key] = (form as any)[f.key] === true ? null : true"
                >Sí</button>
                <button
                  type="button"
                  :class="['px-2 py-1 transition border-l border-gray-200', (form as any)[f.key] === false ? 'bg-red-500 text-white' : 'bg-white text-gray-500 hover:bg-gray-100']"
                  @click="(form as any)[f.key] = (form as any)[f.key] === false ? null : false"
                >No</button>
              </div>
            </div>

            <!-- Reputación (caso especial) -->
            <div class="flex items-center justify-between rounded-lg border border-gray-100 bg-gray-50 px-3 py-2">
              <span class="text-xs text-gray-600">¿Fama de...?</span>
              <div class="flex rounded-lg overflow-hidden border border-gray-200 text-xs shrink-0 ml-2">
                <button
                  type="button"
                  :class="['px-2 py-1 transition', form.reputationHard === true ? 'bg-red-500 text-white' : 'bg-white text-gray-500 hover:bg-gray-100']"
                  @click="form.reputationHard = form.reputationHard === true ? null : true"
                >Hueso</button>
                <button
                  type="button"
                  :class="['px-2 py-1 transition border-l border-gray-200', form.reputationHard === false ? 'bg-green-500 text-white' : 'bg-white text-gray-500 hover:bg-gray-100']"
                  @click="form.reputationHard = form.reputationHard === false ? null : false"
                >Fácil</button>
              </div>
            </div>
          </div>
        </fieldset>

        <!-- Logística -->
        <fieldset class="space-y-2">
          <legend class="text-sm font-semibold text-gray-700">Logística <span class="text-xs font-normal text-gray-400">(opcional)</span></legend>
          <div class="grid gap-2 sm:grid-cols-2">

            <!-- Pasa lista (caso especial con frecuencia) -->
            <div class="rounded-lg border border-gray-100 bg-gray-50 px-3 py-2 space-y-2 sm:col-span-2">
              <div class="flex items-center justify-between">
                <span class="text-xs text-gray-600">¿Pasa lista?</span>
                <div class="flex rounded-lg overflow-hidden border border-gray-200 text-xs shrink-0 ml-2">
                  <button
                    type="button"
                    :class="['px-2 py-1 transition', form.takesAttendance === true ? 'bg-orange-400 text-white' : 'bg-white text-gray-500 hover:bg-gray-100']"
                    @click="form.takesAttendance = form.takesAttendance === true ? null : true"
                  >Sí</button>
                  <button
                    type="button"
                    :class="['px-2 py-1 transition border-l border-gray-200', form.takesAttendance === false ? 'bg-green-500 text-white' : 'bg-white text-gray-500 hover:bg-gray-100']"
                    @click="form.takesAttendance = form.takesAttendance === false ? null : false"
                  >No</button>
                </div>
              </div>
              <div v-if="form.takesAttendance === true" class="flex items-center gap-2">
                <span class="text-xs text-gray-500">¿Con qué frecuencia?</span>
                <div class="flex gap-1">
                  <button
                    v-for="freq in ['siempre', 'a veces', 'raramente']"
                    :key="freq"
                    type="button"
                    :class="['px-2 py-1 rounded text-xs border transition capitalize',
                      form.attendanceFrequency === freq
                        ? 'bg-orange-100 border-orange-400 text-orange-700 font-medium'
                        : 'border-gray-200 bg-white text-gray-500 hover:bg-gray-50']"
                    @click="form.attendanceFrequency = form.attendanceFrequency === freq ? null : freq"
                  >{{ freq }}</button>
                </div>
              </div>
            </div>

            <div v-for="f in [
              { label: '¿Penaliza faltas de ortografía?', key: 'penalizesSpelling' },
              { label: '¿Permite entregar tarde?', key: 'allowsLateSubmissions' },
              { label: '¿Exige asistencia a tutorías?', key: 'requiresTutoringSessions' },
              { label: '¿Clases grabadas / material online?', key: 'hasRecordedClassesOrOnlineMaterial' },
            ]" :key="f.key" class="flex items-center justify-between rounded-lg border border-gray-100 bg-gray-50 px-3 py-2">
              <span class="text-xs text-gray-600">{{ f.label }}</span>
              <div class="flex rounded-lg overflow-hidden border border-gray-200 text-xs shrink-0 ml-2">
                <button
                  type="button"
                  :class="['px-2 py-1 transition', (form as any)[f.key] === true ? 'bg-green-500 text-white' : 'bg-white text-gray-500 hover:bg-gray-100']"
                  @click="(form as any)[f.key] = (form as any)[f.key] === true ? null : true"
                >Sí</button>
                <button
                  type="button"
                  :class="['px-2 py-1 transition border-l border-gray-200', (form as any)[f.key] === false ? 'bg-red-500 text-white' : 'bg-white text-gray-500 hover:bg-gray-100']"
                  @click="(form as any)[f.key] = (form as any)[f.key] === false ? null : false"
                >No</button>
              </div>
            </div>
          </div>
        </fieldset>

        </template><!-- fin secciones opcionales -->

        <p v-if="formNotice" role="status" class="rounded-lg bg-green-50 px-3 py-2 text-sm text-green-700">{{ formNotice }}</p>
        <p v-if="formError" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-600">{{ formError }}</p>

        <button
          type="submit"
          :disabled="submitting || form.scoreDifficulty === null || form.scoreWorkload === null || form.scoreExamDifficulty === null"
          class="rounded-lg bg-purple-700 px-5 py-2 text-white font-medium hover:bg-purple-800 transition disabled:opacity-50"
        >
          {{ submitting ? 'Enviando…' : 'Enviar reseña' }}
        </button>
      </form>
    </section>

    <div v-else-if="!auth.isAuthenticated" class="rounded-xl border border-purple-100 bg-purple-50 p-6 text-center space-y-3">
      <p class="text-purple-800 font-medium">¿Tienes algo que decir sobre este profesor?</p>
      <p class="text-sm text-purple-600">Inicia sesión o crea una cuenta para escribir una reseña.</p>
      <div class="flex justify-center gap-3">
        <RouterLink
          to="/login"
          class="rounded-lg bg-purple-700 px-4 py-2 text-sm text-white font-medium hover:bg-purple-800 transition"
        >Iniciar sesión</RouterLink>
        <RouterLink
          to="/register"
          class="rounded-lg border border-purple-700 px-4 py-2 text-sm text-purple-700 font-medium hover:bg-purple-50 transition"
        >Crear cuenta</RouterLink>
      </div>
    </div>

  </div>

  <div v-else-if="loadError" role="alert" class="rounded-xl border border-gray-200 bg-white shadow-sm p-10 text-center space-y-4">
    <p class="text-gray-700">{{ loadError }}</p>
    <div class="flex justify-center gap-3">
      <button
        type="button"
        class="rounded-lg border border-purple-700 px-4 py-2 text-sm text-purple-700 hover:bg-purple-50 transition"
        @click="load"
      >Reintentar</button>
      <RouterLink to="/" class="rounded-lg bg-purple-700 px-4 py-2 text-sm text-white font-medium hover:bg-purple-800 transition">Volver al inicio</RouterLink>
    </div>
  </div>

  <p v-else class="py-8 text-center text-gray-500">Cargando…</p>

  <!-- Modal de reporte -->
  <Teleport to="body">
    <div v-if="reportTarget" class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 px-4">
      <div class="w-full max-w-sm rounded-xl bg-white shadow-xl p-6 space-y-4">
        <div class="flex items-center justify-between">
          <h3 class="text-sm font-semibold text-gray-700">Reportar: {{ reportTarget.label }}</h3>
          <button @click="reportTarget = null" class="text-gray-400 hover:text-gray-600 text-lg leading-none">✕</button>
        </div>

        <div v-if="reportSuccess" class="rounded-lg bg-green-50 px-3 py-3 text-sm text-green-700">
          Reporte enviado. El equipo de moderación lo revisará.
          <button class="mt-2 block text-xs text-green-600 underline" @click="reportTarget = null">Cerrar</button>
        </div>
        <template v-else>
          <div class="space-y-2">
            <label :for="`${uid}-reportReason`" class="block text-sm font-medium text-gray-700">Motivo</label>
            <select :id="`${uid}-reportReason`" v-model="reportReason"
              class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-purple-500">
              <option value="nombre_inapropiado">Nombre inapropiado</option>
              <option value="nombre_incorrecto">Nombre incorrecto</option>
              <option value="lenguaje_inapropiado">Lenguaje inapropiado</option>
              <option value="spam">Spam</option>
              <option value="otro">Otro</option>
            </select>
          </div>
          <div v-if="reportReason === 'otro'" class="space-y-1">
            <label :for="`${uid}-reportNote`" class="block text-xs font-medium text-gray-600">Explica el motivo</label>
            <textarea :id="`${uid}-reportNote`" v-model="reportNote" rows="2"
              class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-purple-500" />
          </div>
          <p v-if="reportError" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-600">{{ reportError }}</p>
          <button
            :disabled="reportSending || (reportReason === 'otro' && !reportNote.trim())"
            class="w-full rounded-lg bg-red-600 px-4 py-2 text-sm text-white font-medium hover:bg-red-700 transition disabled:opacity-50"
            @click="sendReport"
          >{{ reportSending ? 'Enviando…' : 'Enviar reporte' }}</button>
        </template>
      </div>
    </div>
  </Teleport>
</template>
