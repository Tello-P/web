<script setup lang="ts">
import { computed, nextTick, ref, useTemplateRef, watch } from 'vue'
import { useRouter } from 'vue-router'
import { getByIri, getProfessor, getProfessorSummary } from '../../api/professors'
import { createReview, listMyReviews, updateReview } from '../../api/reviews'
import { listReviewTags } from '../../api/reviewTags'
import ErrorPage from '../../components/layout/ErrorPage.vue'
import ReviewProgress from '../../components/ratings/ReviewProgress.vue'
import ReviewForm from '../../components/review/ReviewForm.vue'
import BaseButton from '../../components/ui/BaseButton.vue'
import LoadError from '../../components/ui/LoadError.vue'
import LoadingNote from '../../components/ui/LoadingNote.vue'
import NoticeBox from '../../components/ui/NoticeBox.vue'
import { setPageTitle } from '../../composables/usePage'
import { useAuthStore } from '../../stores/auth'
import type { Degree, OwnReview, Professor, ProfessorSubject, Subject } from '../../types/api'
import type { ReviewInput, SubjectSummary } from '../../types/ratings'
import { draftKey, dropDraft, readDraft, saveDraft, type ReviewDraft } from '../../utils/draft'
import { errorMessage, errorStatus, existingReviewId } from '../../utils/errors'
import { idOf } from '../../utils/iri'
import { MIN_REVIEWS, plural, QUESTIONS } from '../../utils/ratings'

/** Crear (`pairId`) o editar (`reviewId`) una reseña. */
const { pairId, reviewId } = defineProps<{ pairId?: string; reviewId?: string }>()
const router = useRouter()
const auth = useAuthStore()

type State = 'loading' | 'failed' | 'missing' | 'elsewhere' | 'form' | 'done'
const state = ref<State>('loading')
const pair = ref<ProfessorSubject | null>(null)
const professor = ref<Professor | null>(null)
const subject = ref<Subject | null>(null)
const tags = ref<{ id: string; name: string }[]>([])
const editing = ref<OwnReview | null>(null)
const initial = ref<ReviewDraft | null>(null)
const recovered = ref(false)
const formKey = ref(0)
let key = ''

const asDraft = (r: OwnReview): ReviewDraft => ({
  global: r.scoreGlobal, difficulty: r.scoreDifficulty, workload: r.scoreWorkload, year: r.academicYear, attested: true,
  answers: Object.fromEntries(Object.keys(QUESTIONS).map((k) => [k, r[k as keyof typeof QUESTIONS] ?? null])),
  attendance: r.attendance ?? null, tags: r.tags.map((t) => `/api/review_tags/${t.id}`),
})

async function load() {
  state.value = 'loading'
  try {
    const [me, mine] = await Promise.all([auth.loadMe(), listMyReviews()])
    const review = mine.find((r) => (reviewId ? r.id === reviewId : idOf(r.professorSubject) === pairId)) ?? null
    if (review && !reviewId) return void router.replace({ name: 'review-edit', params: { id: review.id } })
    if (reviewId && !review) { state.value = 'missing'; return }

    pair.value = await getByIri<ProfessorSubject>(review?.professorSubject ?? `/api/professor_subjects/${pairId}`)
    const [found, taught, active] = await Promise.all([
      getProfessor(idOf(pair.value.professor)), getByIri<Subject>(pair.value.subject), listReviewTags(),
    ])
    professor.value = found
    subject.value = taught
    editing.value = review
    const degree = await getByIri<Degree>(taught.degree)
    if (idOf(degree.university) !== me.university?.id) { state.value = 'elsewhere'; return }

    // Al editar se conservan las etiquetas que ya llevaba, aunque estén retiradas.
    const own = (review?.tags ?? []).map((t) => ({ id: `/api/review_tags/${t.id}`, name: t.name }))
    const catalogue = active.filter((t) => t.active).map((t) => ({ id: t['@id'], name: t.name }))
    tags.value = [...catalogue, ...own.filter((t) => !catalogue.some((c) => c.id === t.id))]
    key = draftKey(me.id, idOf(pair.value['@id']))
    const draft = readDraft(key)
    recovered.value = draft !== null
    initial.value = draft ?? (review ? asDraft(review) : null)
    state.value = 'form'
    setPageTitle(review ? 'Editar tu reseña' : 'Tu reseña')
  } catch (e) {
    state.value = errorStatus(e) === 404 ? 'missing' : 'failed'
  }
}
watch(() => [pairId, reviewId], load, { immediate: true })

function startOver() {
  dropDraft(key)
  recovered.value = false
  initial.value = editing.value ? asDraft(editing.value) : null
  formKey.value++
}

const sending = ref(false)
const error = ref('')
const duplicate = ref<string>()
const expired = ref(false)
const result = ref<SubjectSummary | null>(null)
const heading = useTemplateRef('heading')

async function send(input: ReviewInput) {
  sending.value = true
  error.value = ''
  duplicate.value = undefined
  expired.value = false
  try {
    if (editing.value) await updateReview(editing.value.id, input)
    else await createReview(input)
  } catch (e) {
    duplicate.value = existingReviewId(e)
    expired.value = errorStatus(e) === 401
    error.value = expired.value ? 'Tu sesión ha caducado. Lo que has contestado sigue guardado en esta pestaña.'
      : errorStatus(e) === 403 ? 'Solo puedes reseñar a docentes de tu universidad.'
        : errorStatus(e) === 404 ? 'Este docente ya no está disponible.'
          : errorMessage(e, 'No hemos podido guardarla. Lo que has contestado sigue aquí: vuelve a intentarlo.')
    sending.value = false
    return
  }
  dropDraft(key)
  // Cuántas hay ya, para enseñar tu punto entre los demás. Una ficha sin aprobar no tiene resumen.
  const summary = await getProfessorSummary(professor.value!.id).catch(() => null)
  result.value = summary?.subjects.find((s) => s.professorSubject === pair.value!['@id']) ?? null
  sending.value = false
  state.value = 'done'
  await nextTick()
  window.scrollTo({ top: 0 })
  heading.value?.focus()
}

const page = computed(() => `/professors/${professor.value?.id}?asignatura=${pair.value ? idOf(pair.value['@id']) : ''}`)
</script>

<template>
  <ErrorPage v-if="state === 'missing'" title="No se puede reseñar">
    <p>Esta asignatura no está disponible. Busca al docente y elige otra desde su ficha.</p>
  </ErrorPage>
  <div v-else class="page pt-8 pb-16 sm:pt-12">
    <template v-if="state === 'done'">
      <h1 ref="heading" tabindex="-1" class="text-name font-extrabold tracking-[-0.025em]">{{ editing ? 'Reseña guardada' : 'Ya está tu punto' }}</h1>
      <template v-if="result && result.reviewCount < MIN_REVIEWS">
        <ReviewProgress class="mt-10" :count="result.reviewCount" :min="MIN_REVIEWS" mine />
        <p class="mt-2 max-w-reading font-reading text-reading">Cuando {{ result.missing === 1 ? 'llegue una reseña más' : `lleguen ${result.missing} reseñas más` }} se publicará el resumen de {{ subject?.name }}.</p>
      </template>
      <template v-else-if="result">
        <!-- Tu punto, entre los demás. Con más de sesenta, la cifra lo dice mejor. -->
        <div v-if="result.reviewCount <= 60" class="mt-9 flex max-w-reading flex-wrap gap-2 [--dot:1.75rem]" aria-hidden="true">
          <span v-for="i in result.reviewCount" :key="i" :class="['dot animate-land', { 'dot-you': i === result.reviewCount }]" />
        </div>
        <p class="mt-6 max-w-reading font-reading text-lead">Tu reseña ya cuenta: sois {{ plural(result.reviewCount, 'estudiante', 'estudiantes') }} en {{ subject?.name }}.</p>
      </template>
      <p v-else class="mt-5 max-w-reading font-reading text-lead">Se verá cuando aprobemos la propuesta. Te avisaremos por correo.</p>
      <p class="mt-3 max-w-reading font-reading text-reading">Puedes cambiarla o borrarla cuando quieras en <RouterLink class="link" to="/mis-resenas">Mis reseñas</RouterLink>.</p>
      <BaseButton class="mt-7" :to="page">Volver a la ficha</BaseButton>
    </template>

    <template v-else>
      <h1 class="text-name font-extrabold tracking-[-0.025em]">{{ reviewId ? 'Editar tu reseña' : 'Tu reseña' }}</h1>
      <p v-if="subject && professor" class="mt-3 text-lead text-ink-soft">{{ subject.name }}, con {{ professor.fullName }}</p>
      <LoadingNote v-if="state === 'loading'" class="mt-10" />
      <LoadError v-else-if="state === 'failed'" class="mt-10" text="No se ha podido abrir el formulario." @retry="load" />
      <div v-else-if="state === 'elsewhere'" class="mt-8 max-w-reading">
        <p class="font-reading text-reading">Solo se puede reseñar en la propia universidad, y {{ auth.me?.university ? `tu cuenta es de ${auth.me.university.name}` : 'tu cuenta no tiene ninguna asignada' }}.</p>
        <BaseButton class="mt-6" variant="secondary" :to="page">Volver a la ficha</BaseButton>
      </div>
      <template v-else-if="pair && subject">
        <NoticeBox v-if="recovered" class="mt-6 max-w-[42rem]" title="Hemos recuperado lo que dejaste a medias">
          Se guarda solo en esta pestaña y se borra al cerrarla.
          <button type="button" class="link block min-h-11 font-semibold" @click="startOver">Empezar de cero</button>
        </NoticeBox>
        <ReviewForm
          :key="formKey" class="mt-10 sm:mt-12" :professor-subject="pair['@id']" :subject="subject" :tags="tags" :initial="initial" :editing="!!editing" :sending="sending" :error="error"
          @change="saveDraft(key, $event)" @submit="send"
        >
          <template #error>
            <RouterLink v-if="duplicate" class="link ml-1 inline-flex min-h-11 items-center font-semibold" :to="{ name: 'review-edit', params: { id: duplicate } }">Editar la que ya tienes</RouterLink>
            <RouterLink v-if="expired" class="link ml-1 inline-flex min-h-11 items-center font-semibold" :to="{ name: 'login', query: { redirect: $route.fullPath } }">Entrar de nuevo</RouterLink>
          </template>
        </ReviewForm>
      </template>
    </template>
  </div>
</template>
