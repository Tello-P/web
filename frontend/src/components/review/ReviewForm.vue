<script setup lang="ts">
import { computed, nextTick, reactive, ref, useId, useTemplateRef, watch } from 'vue'
import type { Attendance, PublicReview, QuestionKey, ReviewInput } from '../../types/ratings'
import { academicYear, ATTENDANCE, formatList, MEASURES, QUESTION_GROUPS, QUESTIONS, reviewableYears } from '../../utils/ratings'
import { focusFirstError } from '../../utils/focus'
import type { ReviewDraft } from '../../utils/draft'
import BaseButton from '../ui/BaseButton.vue'
import ChoiceField from '../ui/ChoiceField.vue'
import FieldError from '../ui/FieldError.vue'
import NoticeBox from '../ui/NoticeBox.vue'
import ScaleField from '../ui/ScaleField.vue'
import TagPicker from '../ui/TagPicker.vue'
import YesNoField from '../ui/YesNoField.vue'
import ReviewRow from './ReviewRow.vue'

/** Tres notas, curso y declaración bastan para publicar. El resto es opcional y va después. */
const { professorSubject, tags, subject, initial = null } = defineProps<{
  professorSubject: string
  subject: { id: string; name: string }
  tags: { id: string; name: string }[]
  /** Reseña que se edita o borrador recuperado. */
  initial?: ReviewDraft | null
  editing?: boolean
  sending?: boolean
  /** Mensaje del servidor: qué ha pasado y qué hacer. */
  error?: string
}>()
const emit = defineEmits<{ submit: [ReviewInput]; change: [ReviewDraft] }>()

const id = useId()
const root = useTemplateRef<HTMLFormElement>('root')
const years = reviewableYears().map((y) => ({ value: y, text: academicYear(y) }))
const attendanceOptions = (Object.keys(ATTENDANCE) as Attendance[]).map((value) => ({ value, text: ATTENDANCE[value] }))
const keys = Object.keys(QUESTIONS) as QuestionKey[]

const form = reactive({
  global: initial?.global ?? null,
  difficulty: initial?.difficulty ?? null,
  workload: initial?.workload ?? null,
  // Un curso que ya no se puede reseñar hay que volver a elegirlo.
  year: years.some((y) => y.value === initial?.year) ? initial!.year : null,
  attested: initial?.attested ?? false,
  answers: Object.fromEntries(keys.map((k) => [k, initial?.answers[k] ?? null])) as Record<QuestionKey, boolean | null>,
  attendance: initial?.attendance ?? null,
  tags: (initial?.tags ?? []).filter((id) => tags.some((t) => t.id === id)),
})
watch(form, () => emit('change', JSON.parse(JSON.stringify(form)) as ReviewDraft))
// Si no es tipo test, la penalización deja de tener sentido y no se envía.
watch(() => form.answers.examIsTest, (test) => { if (test !== true) form.answers.wrongAnswerPenalty = null })

const missingScores = computed(() => [
  form.global === null && 'la valoración',
  form.difficulty === null && 'la dificultad',
  form.workload === null && 'la carga',
].filter((m): m is string => !!m))
const missing = computed(() => [
  missingScores.value.length > 1 ? `${missingScores.value.length} notas` : missingScores.value[0],
  form.year === null && 'el curso',
  !form.attested && 'la declaración',
].filter((m): m is string => !!m))
const ready = computed(() => missing.value.length === 0)
const tried = ref(false)
const need = (empty: boolean, text: string) => (tried.value && empty ? text : '')

const preview = computed<PublicReview | null>(() => {
  if (form.global === null || form.difficulty === null || form.workload === null || form.year === null) return null
  return {
    publicId: 'preview', professorSubject, subject, academicYear: form.year,
    scoreGlobal: form.global, scoreDifficulty: form.difficulty, scoreWorkload: form.workload,
    ...form.answers, attendance: form.attendance, tags: tags.filter((t) => form.tags.includes(t.id)), likeCount: 0,
  }
})

async function submit() {
  tried.value = true
  if (!ready.value) {
    await nextTick()
    focusFirstError(root.value)
    return
  }
  emit('submit', {
    professorSubject,
    scoreGlobal: form.global!, scoreDifficulty: form.difficulty!, scoreWorkload: form.workload!,
    academicYear: form.year!, attested: true,
    ...form.answers, attendance: form.attendance, tags: [...form.tags],
  })
}
</script>

<template>
  <form ref="root" novalidate class="grid items-start gap-x-16 lg:grid-cols-[minmax(0,42rem)_minmax(0,1fr)]" @submit.prevent="submit">
    <div class="min-w-0">
      <div class="space-y-10">
        <ScaleField v-model="form.global" :label="MEASURES.global.label" hint="En general, qué tal da esta asignatura." :low="MEASURES.global.low" :high="MEASURES.global.high" :error="need(form.global === null, 'Elige una nota del 1 al 10.')" />
        <ScaleField v-model="form.difficulty" :label="MEASURES.difficulty.label" hint="Cuánto cuesta aprobarla." :low="MEASURES.difficulty.low" :high="MEASURES.difficulty.high" :error="need(form.difficulty === null, 'Elige una nota de dificultad.')" />
        <ScaleField v-model="form.workload" :label="MEASURES.workload.label" hint="Cuánto trabajo pide durante el curso." :low="MEASURES.workload.low" :high="MEASURES.workload.high" :error="need(form.workload === null, 'Elige una nota de carga de trabajo.')" />
        <ChoiceField v-model="form.year" label="¿Qué curso la hiciste?" :options="years" :error="need(form.year === null, 'Elige el curso en el que la hiciste.')" />
        <div>
          <label class="flex min-h-11 cursor-pointer items-start gap-3 text-body">
            <input
              v-model="form.attested" type="checkbox" :aria-invalid="!!need(!form.attested, '1') || undefined" :aria-describedby="need(!form.attested, `${id}-attest`) || undefined"
              class="mt-0.5 size-6 shrink-0 cursor-pointer accent-ink"
            >
            <span class="font-semibold">He cursado esta asignatura con este docente.</span>
          </label>
          <FieldError v-if="need(!form.attested, '1')" :id="`${id}-attest`" text="Solo puedes reseñar asignaturas que has cursado con este docente." />
        </div>
      </div>

      <section class="mt-14" :aria-labelledby="`${id}-more`">
        <h2 :id="`${id}-more`" class="text-title font-bold tracking-tight">Si tienes un minuto más</h2>
        <p class="mt-2 font-reading text-reading">Todo esto es opcional. Contesta solo lo que sepas: lo que dejes en blanco no cuenta como un no.</p>
        <div v-for="g in QUESTION_GROUPS" :key="g.title" class="mt-9">
          <h3 class="text-lead font-bold">{{ g.title }}</h3>
          <div class="mt-4 space-y-6">
            <template v-for="k in g.keys" :key="k">
              <YesNoField v-if="k !== 'wrongAnswerPenalty' || form.answers.examIsTest" v-model="form.answers[k]" :label="QUESTIONS[k].ask" />
            </template>
            <ChoiceField v-if="g.title === 'En clase'" v-model="form.attendance" optional label="¿Hace falta ir a clase?" :options="attendanceOptions" />
          </div>
        </div>
        <TagPicker v-model="form.tags" class="mt-10" label="Etiquetas que la describen" :options="tags" />
      </section>
    </div>

    <aside :class="['mt-14 lg:sticky lg:top-8 lg:mt-0', { 'max-lg:hidden': !preview }]" :aria-labelledby="`${id}-preview`">
      <h2 :id="`${id}-preview`" class="text-lead font-bold">Así se verá</h2>
      <p class="mt-1 text-note text-ink-soft">Sin tu nombre, tu correo ni la fecha. Pero si hay pocas reseñas, tu docente podría imaginar quién eres.</p>
      <ul v-if="preview" class="@container mt-4"><ReviewRow :review="preview" preview /></ul>
      <p v-else class="mt-4 rounded-panel border-[1.5px] border-dashed border-edge p-5 text-ink-soft">Elige las tres notas y el curso y aparecerá aquí.</p>
    </aside>

    <div class="sticky bottom-0 z-10 -mx-4 mt-10 border-t border-line bg-paper px-4 py-3 sm:mx-0 sm:px-0 lg:col-span-2">
      <NoticeBox v-if="error" tone="error" :title="editing ? 'No se ha guardado' : 'No se ha publicado'" class="mb-3">{{ error }}<slot name="error" /></NoticeBox>
      <div class="flex items-center justify-between gap-4 sm:justify-start sm:gap-6">
        <BaseButton type="submit" class="order-2 shrink-0 sm:order-0" :loading="sending">{{ editing ? (sending ? 'Guardando' : 'Guardar cambios') : sending ? 'Publicando' : 'Publicar reseña' }}</BaseButton>
        <p class="text-note" aria-live="polite">
          <template v-if="ready"><strong class="font-bold">{{ editing ? 'Ya puedes guardar.' : 'Ya puedes publicar.' }}</strong><span class="max-sm:sr-only"> Lo opcional puede quedarse en blanco.</span></template>
          <template v-else>Falta: {{ formatList(missing) }}.</template>
        </p>
      </div>
    </div>
  </form>
</template>
